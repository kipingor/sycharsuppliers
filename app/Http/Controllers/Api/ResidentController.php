<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Resident;
use App\Http\Requests\StoreResidentRequest;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class ResidentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Resident::class);

        $query = Resident::with(['meters.account', 'meters.readings' => fn ($readings) => $readings->latest('reading_date')->limit(1)]);

        if ($request->filled('search')) {
            $term = $request->input('search');
            $query->where(fn ($residents) => $residents
                ->where('name', 'like', "%{$term}%")
                ->orWhere('phone', 'like', "%{$term}%")
                ->orWhere('account_number', 'like', "%{$term}%"));
        }

        $residents = $query->orderBy('name')->paginate(min((int) $request->input('per_page', 50), 100));

        return response()->json([
            'data' => $residents->getCollection()->map(fn (Resident $resident) => $this->toMobileArray($resident)),
            'meta' => [
                'total' => $residents->total(),
                'current_page' => $residents->currentPage(),
                'last_page' => $residents->lastPage(),
            ],
        ]);
    }

    public function show($id): JsonResponse
    {
        $this->authorize('viewAny', Resident::class);

        $resident = Resident::with(['meters.account', 'meters.readings' => fn ($readings) => $readings->latest('reading_date')->limit(1)])
            ->findOrFail($id);

        return response()->json(['data' => $this->toMobileArray($resident)]);
    }

    public function store(StoreResidentRequest $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|unique:residents,email',
            'phone' => 'nullable|string|unique:residents,phone',
            'address' => 'nullable|string',
        ]);

        $resident = Resident::create($request->all());

        return response()->json(['message' => 'Resident created successfully', 'resident' => $resident]);
    }

    public function activate($id)
    {
        $resident = Resident::findOrFail($id);
        $resident->activate();

        return response()->json(['message' => 'Resident activated successfully']);
    }

    public function deactivate($id)
    {
        $resident = Resident::findOrFail($id);
        $resident->deactivate();

        return response()->json(['message' => 'Resident deactivated successfully']);
    }

    private function toMobileArray(Resident $resident): array
    {
        $accounts = $resident->meters->pluck('account')->filter()->unique('id');

        return [
            'id' => $resident->id,
            'name' => $resident->name,
            'email' => $resident->email,
            'phone' => $resident->phone ?? '', // the mobile app searches this as text
            'address' => $resident->address,
            'account_number' => $resident->account_number,
            'account_id' => $accounts->first()?->id,
            'balance' => (float) $accounts->sum(fn ($account) => $account->getCurrentBalance()),
            'meters_count' => $resident->meters->count(),
            'meters' => $resident->meters,
            'status' => $resident->status,
        ];
    }
}

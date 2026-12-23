<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMeterReadingRequest;
use App\Http\Resources\MeterReadingResource;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Models\MeterReading;
use App\Models\Meter;
use App\Services\Meter\MeterReadingService;
use Illuminate\Validation\ValidationException;

class MeterReadingController extends Controller
{
    public function __construct(
        protected MeterReadingService $meterReadingService
    ) {}

    /**
     * Display a listing of meter readings
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', MeterReading::class);

        $query = MeterReading::with(['meter.account', 'reader']);

        // Apply filters
        if ($request->has('meter_id')) {
            $query->where('meter_id', $request->meter_id);
        }

        if ($request->has('reading_type')) {
            $query->where('reading_type', $request->reading_type);
        }

        if ($request->has('from_date')) {
            $query->where('reading_date', '>=', $request->from_date);
        }

        if ($request->has('to_date')) {
            $query->where('reading_date', '<=', $request->to_date);
        }

        $readings = $query->latest('reading_date')->paginate($request->per_page ?? 15);

        return response()->json([
            'data' => MeterReadingResource::collection($readings),
            'meta' => [
                'current_page' => $readings->currentPage(),
                'last_page' => $readings->lastPage(),
                'per_page' => $readings->perPage(),
                'total' => $readings->total(),
            ],
        ]);
    }

    /**
     * Display the specified meter reading
     */
    public function show(MeterReading $meterReading): JsonResponse
    {
        $this->authorize('viewAny', MeterReading::class);

        $meterReading->load(['meter.account', 'reader']);

        return response()->json([
            'data' => MeterReadingResource::make($meterReading),
        ]);
    }

    /**
     * Store a newly created meter reading
     */
    public function store(StoreMeterReadingRequest $request): JsonResponse
    {
        try {
            $reading = $this->meterReadingService->createReading($request->validated());

            return response()->json([
                'message' => 'Meter reading recorded successfully',
                'data' => MeterReadingResource::make($reading->load(['meter.account', 'reader'])),
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to record meter reading',
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Store multiple meter readings (e.g. from offline mobile sync)
     */
    public function bulkStore(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('create', MeterReading::class), 403);

        $validated = $request->validate([
            'readings' => 'required|array|min:1',
            'readings.*.meter_id' => 'required|integer|exists:meters,id',
            'readings.*.reading_value' => 'required|numeric|min:0',
            'readings.*.reading_date' => 'required|date|before_or_equal:today',
            'readings.*.reading_type' => 'nullable|in:actual,estimated',
            'readings.*.notes' => 'nullable|string|max:500',
        ]);

        // Same rule as the single-reading form: only billing staff may estimate.
        abort_if(
            collect($validated['readings'])->contains('reading_type', 'estimated')
                && !$request->user()->can('createEstimated', MeterReading::class),
            403
        );

        try {
            $userId = $request->user()?->id;
            $readingsWithReader = array_map(function ($item) use ($userId) {
                if ($userId && !isset($item['reader_id'])) {
                    $item['reader_id'] = $userId;
                }
                return $item;
            }, $validated['readings']);

            $results = $this->meterReadingService->createBulkReadings(
                $readingsWithReader,
                ['source' => 'mobile_app_sync', 'user_id' => $userId]
            );

            return response()->json([
                'message' => 'Sync processed successfully',
                'synced_count' => count($results['created']),
                'failed_count' => count($results['failed']),
                'created' => MeterReadingResource::collection($results['created']),
                'failed' => $results['failed'],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Bulk sync failed',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Attach a dial photo to a reading the same person uploaded earlier
     */
    public function storePhoto(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('create', MeterReading::class), 403);

        $validated = $request->validate([
            'meter_id' => 'required|integer',
            'reading_date' => 'required|date',
            'photo' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        $reading = MeterReading::where('meter_id', $validated['meter_id'])
            ->whereDate('reading_date', $validated['reading_date'])
            ->where('reader_id', $request->user()->id)
            ->first();

        // The app drops a photo on a 422 and retries on anything else.
        if (!$reading) {
            throw ValidationException::withMessages(['photo' => 'There is no reading of yours for this photo.']);
        }

        // Evidence is never replaced, so a resend after a lost reply changes nothing.
        if (!$reading->photo_path) {
            $path = $request->file('photo')->store('meter-photos', 'local');
            abort_unless($path, 500, 'The photo could not be stored.');
            $reading->update(['photo_path' => $path]);
        }

        return response()->json(['message' => 'Photo saved']);
    }

    /**
     * Update the specified meter reading
     */
    public function update(Request $request, MeterReading $meterReading): JsonResponse
    {
        $this->authorize('update', $meterReading);

        $validated = $request->validate([
            'reading_date' => 'sometimes|date|before_or_equal:today',
            'reading' => 'sometimes|numeric|min:0',
            'reading_type' => 'sometimes|in:actual,estimated,correction',
            'notes' => 'nullable|string|max:500',
        ]);

        try {
            $this->meterReadingService->updateReading($meterReading, $validated);

            return response()->json([
                'message' => 'Reading updated successfully',
                'data' => MeterReadingResource::make($meterReading->fresh(['meter.account', 'reader'])),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update reading',
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Remove the specified meter reading
     */
    public function destroy(MeterReading $meterReading): JsonResponse
    {
        $this->authorize('delete', $meterReading);

        try {
            $this->meterReadingService->deleteReading($meterReading);

            return response()->json([
                'message' => 'Reading deleted successfully',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to delete reading',
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Get the last reading for a specific meter
     */
    public function getLastReading(Meter $meter): JsonResponse
    {
        $this->authorize('viewAny', MeterReading::class);

        $lastReading = MeterReading::where('meter_id', $meter->id)
            ->with('reader')
            ->orderBy('reading_date', 'desc')
            ->first();

        if (!$lastReading) {
            return response()->json([
                'data' => null,
                'message' => 'No readings found for this meter',
            ]);
        }

        return response()->json([
            'data' => MeterReadingResource::make($lastReading),
        ]);
    }

    /**
     * Get readings for a specific meter
     */
    public function forMeter(Request $request, Meter $meter): JsonResponse
    {
        $this->authorize('viewAny', MeterReading::class);

        $readings = $meter->readings()
            ->with('reader')
            ->latest('reading_date')
            ->paginate($request->per_page ?? 20);

        return response()->json([
            'data' => MeterReadingResource::collection($readings),
            'meta' => [
                'current_page' => $readings->currentPage(),
                'last_page' => $readings->lastPage(),
                'per_page' => $readings->perPage(),
                'total' => $readings->total(),
                'meter' => [
                    'id' => $meter->id,
                    'meter_number' => $meter->meter_number,
                    'meter_name' => $meter->meter_name,
                    'latest_reading' => $meter->getLatestReadingValue(),
                    'average_consumption' => $meter->getAverageMonthlyConsumption(),
                ],
            ],
        ]);
    }

    /**
     * Get consumption statistics for a meter
     */
    public function getConsumptionStats(Request $request, Meter $meter): JsonResponse
    {
        $this->authorize('viewAny', MeterReading::class);

        $period = $request->input('period', 'month'); // day, week, month, year

        $startDate = match($period) {
            'day' => now()->subDay(),
            'week' => now()->subWeek(),
            'year' => now()->subYear(),
            default => now()->subMonth(),
        };

        $readings = $meter->readings()
            ->where('reading_date', '>=', $startDate)
            ->orderBy('reading_date')
            ->get();

        $totalConsumption = $readings->sum('consumption');
        $averageConsumption = $readings->avg('consumption');
        $readingsCount = $readings->count();

        return response()->json([
            'data' => [
                'period' => $period,
                'start_date' => $startDate->toDateString(),
                'end_date' => now()->toDateString(),
                'total_consumption' => round($totalConsumption, 2),
                'average_consumption' => round($averageConsumption, 2),
                'readings_count' => $readingsCount,
                'readings' => MeterReadingResource::collection($readings),
            ],
        ]);
    }
}
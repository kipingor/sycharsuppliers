<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Clearance letter — {{ $account->name }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5pt; color: #1a1a2e; line-height: 1.6; padding: 30pt; }
        h1 { font-size: 15pt; margin: 24pt 0 12pt; }
        .company { font-size: 15pt; font-weight: bold; color: #1a56db; }
        .muted { font-size: 9pt; color: #555; }
        table { width: 100%; border-collapse: collapse; margin: 12pt 0; }
        th, td { border: 1px solid #dde4f5; padding: 6pt 8pt; text-align: left; }
    </style>
</head>
<body>
    <div class="company">{{ config('app.company_name', config('app.name')) }}</div>
    <div class="muted">
        @if(config('app.company_phone'))Tel: {{ config('app.company_phone') }}<br>@endif
        @if(config('app.company_email'))Email: {{ config('app.company_email') }}@endif
    </div>

    <p>{{ now()->format('d F Y') }}</p>

    <h1>Water account clearance</h1>

    <p>
        This confirms that <strong>{{ $account->name }}</strong>, account <strong>{{ $account->account_number }}</strong>,
        has paid all water bills on this account and owes nothing as of the date of this letter.
        The account is closed and the {{ $handovers->count() > 1 ? 'meters were' : 'meter was' }} handed over as shown below.
    </p>

    <table>
        <tr><th>Meter</th><th>Location</th><th>Handed over</th><th>Final reading</th></tr>
        @foreach($handovers as $handover)
        <tr>
            <td>{{ $handover->meter?->meter_number }}</td>
            <td>{{ $handover->meter?->location ?? $account->address }}</td>
            <td>{{ $handover->handover_date->format('d M Y') }}</td>
            <td>{{ $handover->reading ? number_format($handover->reading->reading_value, 2) . ' m³' : 'Not recorded' }}</td>
        </tr>
        @endforeach
    </table>
</body>
</html>

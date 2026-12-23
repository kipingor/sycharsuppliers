<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }}</title>
    <style>
        body { font-family: system-ui, sans-serif; color: #1a1a2e; background: #f8faff; line-height: 1.6; margin: 0; padding: 48px 20px; }
        main { max-width: 420px; margin: 0 auto; background: #fff; border: 1px solid #dde4f5; border-radius: 8px; padding: 24px; }
        h1 { font-size: 22px; margin: 8px 0; }
        .company { font-weight: bold; color: #1a56db; }
    </style>
</head>
<body>
    <main>
        <div class="company">{{ config('app.company_name') }}</div>
        <h1>{{ $title }}</h1>
        <p>{{ $text }}</p>
        @if(config('app.company_phone'))<p>Questions? Call {{ config('app.company_phone') }}.</p>@endif
    </main>
</body>
</html>

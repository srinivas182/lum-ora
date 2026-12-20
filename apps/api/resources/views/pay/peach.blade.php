<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Pay securely · Lumora</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; background: #F5F7FA; color: #17202D; }
        main { max-width: 520px; margin: 0 auto; padding: 32px 20px; }
        .card { background: #fff; border: 1px solid #E2E6EC; border-radius: 24px; padding: 24px; }
        h1 { font-size: 26px; margin: 0 0 6px; }
        p { color: #647084; margin: 0 0 16px; line-height: 1.5; }
        .amount { font-size: 20px; font-weight: 800; color: #17202D; }
        a { color: #17202D; font-weight: 700; }
        .lock { display: inline-block; padding: 4px 10px; border-radius: 999px; background: #FFF4C2; font-size: 13px; font-weight: 700; margin-bottom: 12px; }
    </style>
    {{-- Peach Payments card form (COPYandPAY). Card details go straight to Peach; Lumora never sees them. --}}
    <script src="{{ $widget }}"></script>
    <script>var wpwlOptions = { style: "card", locale: "en", requireCvv: true, showCVVHint: true, brandDetection: true };</script>
</head>
<body>
<main>
    <div class="card">
        <span class="lock">🔒 Secured by Peach Payments</span>
        <h1>{{ $title }}</h1>
        <p class="amount">{{ $amount }}</p>
        <p>{{ $note }}</p>
        <form action="{{ $result }}" class="paymentWidgets" data-brands="VISA MASTER AMEX"></form>
        <p style="margin-top:16px"><a href="{{ $cancel }}">Cancel and go back</a></p>
    </div>
</main>
</body>
</html>

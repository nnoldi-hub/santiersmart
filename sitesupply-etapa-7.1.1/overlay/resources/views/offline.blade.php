<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#ea580c">
    <title>Fără conexiune · {{ config('app.name', 'SiteSupply') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; background: #f6f7f9; color: #111827; padding: 24px; box-sizing: border-box; }
        .box { max-width: 360px; text-align: center; background: #fff; border: 1px solid #e5e7eb; border-radius: 16px; padding: 32px 24px; }
        h1 { font-size: 18px; margin: 16px 0 8px; }
        p { color: #6b7280; font-size: 14px; line-height: 1.5; margin: 0 0 20px; }
        button { background: #ea580c; color: #fff; border: 0; border-radius: 10px; padding: 12px 20px; font-size: 15px; font-weight: 600; cursor: pointer; }
    </style>
</head>
<body>
    <div class="box">
        <img src="/icons/favicon.svg" alt="" width="48" height="48">
        <h1>Nu există conexiune la internet</h1>
        <p>Verifică semnalul sau rețeaua Wi-Fi. Pagina se reîncarcă automat când revine conexiunea.</p>
        <button type="button" onclick="location.reload()">Încearcă din nou</button>
    </div>
    <script>window.addEventListener('online', () => location.reload());</script>
</body>
</html>

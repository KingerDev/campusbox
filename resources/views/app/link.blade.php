<!DOCTYPE html>
<html lang="sk">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    <title>CampusBox</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #FFF2E4; color: #2A1D16; font-family: system-ui, -apple-system, sans-serif; }
        main { max-width: 360px; padding: 32px 24px; }
        h1 { font-size: 30px; line-height: 1.05; letter-spacing: -.02em; margin: 0 0 12px; }
        p { font-size: 16px; line-height: 1.45; color: #77604F; margin: 0 0 24px; }
        a { display: flex; justify-content: space-between; align-items: center; height: 56px; padding: 0 20px; border-radius: 18px; background: #DB3B22; color: #fff; font-weight: 700; font-size: 17px; text-decoration: none; }
    </style>
</head>
<body>
<main>
    <h1>Dokonči overenie v appke</h1>
    <p>Odkaz otvor na telefóne, kde máš nainštalovaný CampusBox. Ak sa appka neotvorila sama, ťukni na tlačidlo.</p>
    <a href="{{ $deepLink }}"><span>Otvoriť CampusBox</span><span>→</span></a>
</main>
<script>window.location.replace(@json($deepLink));</script>
</body>
</html>

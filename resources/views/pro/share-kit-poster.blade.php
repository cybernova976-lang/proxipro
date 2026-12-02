<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Affichette Prokejem - {{ $kit['name'] }}</title>
    <style>
        @@page { margin: 0; }
        body { margin: 0; font-family: 'DejaVu Sans', sans-serif; color: #0f172a; text-align: center; }
        .brand { padding: 11mm 0 10mm; background: #4338ca; color: #ffffff; font-size: 26pt; font-weight: bold; letter-spacing: 6pt; }
        .intro { margin-top: 15mm; color: #64748b; font-size: 13pt; }
        .name { margin: 4mm 18mm 0; font-size: 30pt; font-weight: bold; line-height: 1.15; }
        .trade { margin: 3mm 18mm 0; color: #4338ca; font-size: 16pt; font-weight: bold; }
        .qr { margin-top: 11mm; }
        .qr img { width: 112mm; height: 112mm; }
        .call { margin: 7mm 18mm 0; font-size: 17pt; font-weight: bold; line-height: 1.3; }
        .how { margin: 3mm 18mm 0; color: #475569; font-size: 12pt; }
        .url { margin: 9mm 18mm 0; color: #4338ca; font-size: 12pt; }
    </style>
</head>
<body>
    <div class="brand">PROKEJEM</div>
    <div class="intro">Retrouvez-moi sur Prokejem</div>
    <div class="name">{{ $kit['name'] }}</div>
    @if($kit['trade'] || $kit['city'])
        <div class="trade">{{ collect([$kit['trade'], $kit['city']])->filter()->implode(' · ') }}</div>
    @endif
    <div class="qr"><img src="data:image/svg+xml;base64,{{ base64_encode($kit['qrSvg']) }}" alt="QR code du profil"></div>
    <div class="call">Scannez pour voir mon profil et me contacter</div>
    <div class="how">Ouvrez l’appareil photo de votre téléphone et visez le code.</div>
    <div class="url">{{ $kit['shortUrl'] }}</div>
</body>
</html>

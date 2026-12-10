<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tu amigo secreto</title>
    <style>
        :root {
            --bg: #fff7f2;
            --card: #ffffff;
            --ink: #2b1f1a;
            --muted: #6b5b55;
            --accent: #c94b4b;
            --accent-2: #2f8f6b;
            --line: #f0ddd6;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: "Segoe UI", system-ui, -apple-system, sans-serif;
            background: radial-gradient(circle at top, #ffe9df 0, var(--bg) 55%);
            color: var(--ink);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px 16px;
        }
        .card {
            width: 100%;
            max-width: 520px;
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 24px;
            padding: 28px 22px;
            box-shadow: 0 12px 40px rgba(90, 40, 30, 0.10);
            text-align: center;
        }
        .gift {
            width: 72px;
            height: 72px;
            margin: 0 auto 14px;
            border-radius: 20px;
            background: #fff0ec;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 34px;
        }
        h1 {
            margin: 0 0 6px;
            font-size: 28px;
            line-height: 1.15;
        }
        .sub {
            margin: 0 0 22px;
            color: var(--muted);
            font-size: 15px;
        }
        .hello {
            font-size: 16px;
            margin: 0 0 18px;
        }
        .label {
            font-size: 13px;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--muted);
            margin-bottom: 10px;
            font-weight: 700;
        }
        .reveal {
            background: linear-gradient(180deg, #fff6f4, #fff);
            border: 2px dashed #efc9c3;
            border-radius: 18px;
            padding: 22px 16px;
            margin: 0 0 20px;
        }
        .name {
            font-size: 34px;
            font-weight: 800;
            color: var(--accent);
            line-height: 1.15;
            word-break: break-word;
        }
        .details {
            text-align: left;
            background: #fbf7f5;
            border-radius: 14px;
            padding: 14px 16px;
            margin: 0 0 18px;
        }
        .row { margin: 8px 0; font-size: 14px; color: #3f3330; }
        .row strong { color: var(--ink); }
        .secret {
            margin: 0;
            font-size: 13px;
            color: var(--muted);
        }
        .footer {
            margin-top: 18px;
            font-size: 12px;
            color: #8a7b75;
        }
    </style>
</head>
<body>
    <main class="card">
        <div class="gift">🎁</div>
        <h1>Amigo Secreto</h1>
        <p class="sub">{{ $drawName }}</p>

        <p class="hello">Hola, <strong>{{ $giverName }}</strong> 👋</p>

        <div class="label">Te tocó regalarle a</div>
        <div class="reveal">
            <div class="name">{{ $receiverName }}</div>
        </div>

        @if($eventDate || $budget || $organizerMessage)
            <div class="details">
                @if($eventDate)
                    <div class="row"><strong>📅 Fecha:</strong> {{ $eventDate }}</div>
                @endif
                @if($budget)
                    <div class="row"><strong>💰 Presupuesto:</strong> {{ $budget }}</div>
                @endif
                @if($organizerMessage)
                    <div class="row"><strong>💬 Mensaje:</strong> {{ $organizerMessage }}</div>
                @endif
            </div>
        @endif

        <p class="secret">🤫 Guárdalo en secreto. Este enlace es solo para ti.</p>
        <div class="footer">Hecho con cariño para este intercambio.</div>
    </main>
</body>
</html>

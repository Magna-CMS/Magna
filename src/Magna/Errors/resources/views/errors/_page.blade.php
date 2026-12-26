{{--
    The shell every Magna error page shares.

    Self-contained on purpose: inline CSS, an inline SVG mark, system fonts, no
    Vite manifest, no asset URL, no $errors bag, no setting. An error page is
    what renders when everything else is broken, so it depends on nothing that
    can be.

    Parameters (via @extends): $code (string), $title (string),
    $action ('home' | 'retry' | null). Sections: message, details (optional).
--}}
@php($action = $action ?? null)
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light dark">
    <title>{{ $title }}</title>
    <style>
        :root {
            --bg: #f7f7fb;
            --glow-a: rgba(99, 102, 241, .14);
            --glow-b: rgba(139, 92, 246, .10);
            --text: #0f172a;
            --muted: #5b6477;
            --rule: rgba(15, 23, 42, .08);
            --button-text: #ffffff;
            --ghost-bg: rgba(15, 23, 42, .04);
            --panel: rgba(255, 255, 255, .7);
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --bg: #0b1020;
                --glow-a: rgba(99, 102, 241, .22);
                --glow-b: rgba(139, 92, 246, .16);
                --text: #e7ecf6;
                --muted: #94a3c0;
                --rule: rgba(255, 255, 255, .08);
                --ghost-bg: rgba(255, 255, 255, .05);
                --panel: rgba(18, 26, 48, .7);
            }
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        html, body { height: 100%; }
        body {
            font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background:
                radial-gradient(900px 480px at 85% -10%, var(--glow-a), transparent 60%),
                radial-gradient(700px 420px at 5% 110%, var(--glow-b), transparent 60%),
                var(--bg);
            color: var(--text);
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            padding: 32px 24px;
            -webkit-font-smoothing: antialiased;
        }
        .brand { display: inline-flex; align-items: center; gap: 10px; text-decoration: none; color: inherit; }
        .brand svg { display: block; width: 28px; height: 28px; }
        .brand-name { font-size: 18px; font-weight: 700; letter-spacing: -.02em; }
        main {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 48px 0;
        }
        .code {
            font-size: clamp(96px, 22vw, 176px);
            font-weight: 800;
            line-height: .9;
            letter-spacing: -.06em;
            font-variant-numeric: tabular-nums;
            background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 55%, #d946ef 100%);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            margin-bottom: 20px;
        }
        h1 { font-size: clamp(22px, 3.2vw, 30px); font-weight: 700; letter-spacing: -.025em; margin-bottom: 12px; }
        .message { max-width: 34rem; color: var(--muted); font-size: 16px; line-height: 1.6; }
        .details {
            max-width: 34rem; margin-top: 24px; padding: 18px 22px; text-align: left;
            background: var(--panel); border: 1px solid var(--rule); border-radius: 14px;
            color: var(--muted); font-size: 14.5px; line-height: 1.6;
        }
        .details p + p, .details p + ul, .details ul + p { margin-top: 10px; }
        .details ul { padding-left: 20px; }
        .details strong { color: var(--text); }
        .actions { margin-top: 32px; display: flex; gap: 12px; flex-wrap: wrap; justify-content: center; }
        .button {
            display: inline-flex; align-items: center; gap: 8px;
            padding: 11px 20px; border-radius: 999px;
            font-size: 14.5px; font-weight: 600; text-decoration: none;
            transition: transform .15s ease, box-shadow .15s ease;
        }
        .button-primary {
            color: var(--button-text);
            background: linear-gradient(135deg, #6366f1, #8b5cf6);
            box-shadow: 0 8px 24px rgba(99, 102, 241, .3);
        }
        .button-ghost { color: var(--text); background: var(--ghost-bg); border: 1px solid var(--rule); }
        .button:hover { transform: translateY(-1px); }
        .button:focus-visible { outline: 2px solid #8b5cf6; outline-offset: 3px; }
        footer { text-align: center; color: var(--muted); font-size: 13px; }
        @media (prefers-reduced-motion: reduce) { .button { transition: none; } .button:hover { transform: none; } }
    </style>
</head>
<body>
<header>
    <a class="brand" href="{{ url('/') }}" aria-label="Magna home">
        <svg viewBox="0 0 34 34" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
            <defs>
                <linearGradient id="magna-error-mark" x1="0" y1="0" x2="34" y2="34">
                    <stop stop-color="#6366f1"/>
                    <stop offset="1" stop-color="#8b5cf6"/>
                </linearGradient>
            </defs>
            <path d="M17 1 31 9v16l-14 8L3 25V9l14-8Z" stroke="url(#magna-error-mark)" stroke-width="2.4" fill="rgba(99,102,241,.08)"/>
            <path d="M10 23V11.5l7 6 7-6V23" stroke="url(#magna-error-mark)" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" fill="none"/>
        </svg>
        <span class="brand-name">Magna</span>
    </a>
</header>
<main>
    <div class="code" aria-hidden="true">{{ $code }}</div>
    <h1>{{ $title }}</h1>
    <p class="message">@yield('message')</p>
    @hasSection('details')
        <div class="details">@yield('details')</div>
    @endif
    @if ($action === 'home')
        <div class="actions">
            <a class="button button-primary" href="{{ url('/') }}">&larr; Back to home</a>
        </div>
    @elseif ($action === 'retry')
        <div class="actions">
            <a class="button button-primary" href="">Try again</a>
            <a class="button button-ghost" href="{{ url('/') }}">Back to home</a>
        </div>
    @endif
</main>
<footer>Error {{ $code }}</footer>
</body>
</html>

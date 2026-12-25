@extends('magna-install::layout')

@section('content')
    <h1>Welcome to Magna</h1>
    <p class="lead">Let's make sure your server is ready. Required items must pass before installation can begin — recommended items can be fixed later.</p>

    @php($required = array_filter($checks, fn ($c) => $c->required))
    @php($recommended = array_filter($checks, fn ($c) => ! $c->required))

    <div class="group-title">Required</div>
    <ul class="checks">
        @foreach ($required as $check)
            <li>
                <div>
                    <div class="check-label">{{ $check->label }}</div>
                    @unless ($check->passed)
                        <div class="check-help">{{ $check->help }}</div>
                    @endunless
                </div>
                <span class="pill {{ $check->passed ? 'pill-ok' : 'pill-fail' }}">{{ $check->passed ? 'PASS' : 'FAIL' }}</span>
            </li>
        @endforeach
    </ul>

    <div class="group-title">Recommended</div>
    <ul class="checks">
        @foreach ($recommended as $check)
            <li>
                <div>
                    <div class="check-label">{{ $check->label }}</div>
                    @unless ($check->passed)
                        <div class="check-help">{{ $check->help }}</div>
                    @endunless
                </div>
                <span class="pill {{ $check->passed ? 'pill-ok' : 'pill-warn' }}">{{ $check->passed ? 'PASS' : 'INFO' }}</span>
            </li>
        @endforeach
    </ul>

    <div class="actions">
        <a class="btn btn-ghost" href="/install">Re-check</a>
        @if ($canContinue)
            <form method="POST" action="/install/verify" style="display:flex;gap:.5rem;align-items:flex-end;flex-wrap:wrap">
                @csrf
                <div style="flex:1;min-width:16rem">
                    <label for="install_token">Install token</label>
                    <input type="text" id="install_token" name="install_token" autocomplete="off" required>
                    <div class="hint">Open <code>{{ $tokenPath }}</code> on the server and paste its contents. Only someone with access to the files can continue.</div>
                </div>
                <button class="btn" type="submit">Continue</button>
            </form>
        @else
            <button class="btn" disabled>Fix required items to continue</button>
        @endif
    </div>
@endsection

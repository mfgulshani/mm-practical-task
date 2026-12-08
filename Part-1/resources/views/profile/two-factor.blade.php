@extends('layouts.app', ['title' => 'Two-factor authentication'])

@section('content')
<p><a href="{{ route('profile.edit') }}">← Profile</a></p>

<div class="card" style="max-width:640px">
    <h1>Two-factor authentication (TOTP)</h1>

    @if (! $user->two_factor_secret)
        {{-- Step 1: not enabled --}}
        <p>Protect your account with a time-based one-time code from an authenticator app
           (Google Authenticator, 1Password, Authy, ...).</p>
        <form method="POST" action="{{ route('two-factor.enable') }}">
            @csrf
            <button type="submit">Enable two-factor authentication</button>
        </form>

    @elseif (! $user->two_factor_confirmed_at)
        {{-- Step 2: secret generated, waiting for the user to prove the authenticator works --}}
        <p>Scan this QR code with your authenticator app, then enter the 6-digit code it shows.</p>
        <div style="background:#fff;display:inline-block;padding:8px">{!! $user->twoFactorQrCodeSvg() !!}</div>
        <p class="hint">Can't scan? Setup key: <code>{{ \Laravel\Fortify\Fortify::currentEncrypter()->decrypt($user->two_factor_secret) }}</code></p>

        <form method="POST" action="{{ route('two-factor.confirm') }}">
            @csrf
            <label for="code">Code</label>
            <input id="code" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" required autofocus>
            @error('code', 'confirmTwoFactorAuthentication') <p class="error">{{ $message }}</p> @enderror
            <div class="actions">
                <button type="submit">Confirm</button>
            </div>
        </form>
        <form method="POST" action="{{ route('two-factor.disable') }}" style="margin-top:.5rem">
            @csrf @method('DELETE')
            <button class="btn-light btn" type="submit">Cancel</button>
        </form>

    @else
        {{-- Step 3: enabled --}}
        <p><strong style="color:var(--ok)">Two-factor authentication is enabled.</strong>
           You'll be asked for a code every time you log in.</p>

        <h2>Recovery codes</h2>
        <p class="hint">Store these somewhere safe. Each can be used once if you lose your device.</p>
        <pre style="background:#f2f4f7;padding:.75rem;border-radius:8px">@foreach ($user->recoveryCodes() as $code){{ $code }}
@endforeach</pre>

        <div class="actions">
            <form method="POST" action="{{ route('two-factor.regenerate-recovery-codes') }}">
                @csrf
                <button class="btn btn-light" type="submit">Regenerate recovery codes</button>
            </form>
            <form method="POST" action="{{ route('two-factor.disable') }}">
                @csrf @method('DELETE')
                <button class="btn-danger" type="submit">Disable 2FA</button>
            </form>
        </div>
    @endif
</div>
@endsection

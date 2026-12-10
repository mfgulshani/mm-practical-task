@extends('layouts.app', ['title' => 'Two-factor authentication'])

@section('content')
<div class="card narrow">
    <h1>Two-factor authentication</h1>
    <p class="hint">Enter the 6-digit code from your authenticator app, or one of your recovery codes.</p>
    <form method="POST" action="{{ route('two-factor.login.store') }}">
        @csrf
        <label for="code">Authentication code</label>
        <input id="code" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" autofocus>
        @error('code') <p class="error">{{ $message }}</p> @enderror

        <label for="recovery_code">Or a recovery code</label>
        <input id="recovery_code" type="text" name="recovery_code" autocomplete="off">
        @error('recovery_code') <p class="error">{{ $message }}</p> @enderror

        <div class="actions"><button type="submit">Verify</button></div>
    </form>
</div>
@endsection

@extends('layouts.app', ['title' => 'Confirm password'])

@section('content')
<div class="card narrow">
    <h1>Confirm your password</h1>
    <p class="hint">This is a security-sensitive area. Please confirm your password to continue.</p>
    <form method="POST" action="{{ route('password.confirm.store') }}">
        @csrf
        <label for="password">Password</label>
        <input id="password" type="password" name="password" required autofocus autocomplete="current-password">
        @error('password') <p class="error">{{ $message }}</p> @enderror
        <div class="actions"><button type="submit">Confirm</button></div>
    </form>
</div>
@endsection

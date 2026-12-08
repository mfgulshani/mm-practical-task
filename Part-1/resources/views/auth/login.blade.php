@extends('layouts.app', ['title' => 'Log in'])

@section('content')
<div class="card narrow">
    <h1>Log in</h1>
    <form method="POST" action="{{ route('login') }}">
        @csrf
        <label for="email">Email</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
        @error('email') <p class="error">{{ $message }}</p> @enderror

        <label for="password">Password</label>
        <input id="password" type="password" name="password" required autocomplete="current-password">
        @error('password') <p class="error">{{ $message }}</p> @enderror

        <label><input type="checkbox" name="remember"> Remember me</label>

        <div class="actions">
            <button type="submit">Log in</button>
            <a href="{{ route('register') }}">Create an account</a>
        </div>
    </form>
</div>
@endsection

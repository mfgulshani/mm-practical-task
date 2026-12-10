@extends('layouts.app', ['title' => 'Profile'])

@section('content')
<h1>Profile</h1>

<div class="card">
    <h2>Profile picture</h2>
    <div class="actions" style="margin:0 0 1rem">
        @if ($user->avatar_path)
            <img class="avatar-lg" src="{{ route('profile.avatar.show') }}" alt="Your profile picture">
        @else
            <div class="avatar-lg"></div>
        @endif
    </div>
    <form method="POST" action="{{ route('profile.avatar.update') }}" enctype="multipart/form-data">
        @csrf
        <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" required>
        <p class="hint">JPEG, PNG or WebP, up to 2 MB. The image is cropped to a square and re-encoded on the server.</p>
        @error('avatar') <p class="error">{{ $message }}</p> @enderror
        <div class="actions"><button type="submit">Upload</button></div>
    </form>
</div>

<div class="card">
    <h2>Two-factor authentication</h2>
    <p>Status:
        @if ($user->hasEnabledTwoFactorAuthentication())
            <strong style="color:var(--ok)">enabled</strong>
        @else
            <strong>not enabled</strong>
        @endif
    </p>
    <a class="btn btn-light" href="{{ route('profile.two-factor') }}">Manage two-factor authentication</a>
</div>
@endsection

@extends('layouts.app', ['title' => 'Add miner'])

@section('content')
<div class="card" style="max-width:560px">
    <h1>Add miner</h1>
    <form method="POST" action="{{ route('miners.store') }}">
        @csrf
        <label for="name">Name</label>
        <input id="name" type="text" name="name" value="{{ old('name') }}" maxlength="100" required>
        @error('name') <p class="error">{{ $message }}</p> @enderror

        <label for="ip_address">IP address</label>
        <input id="ip_address" type="text" name="ip_address" value="{{ old('ip_address') }}" placeholder="192.168.1.50" required>
        @error('ip_address') <p class="error">{{ $message }}</p> @enderror

        <label for="pool_url">Pool URL</label>
        <input id="pool_url" type="text" name="pool_url" value="{{ old('pool_url') }}" placeholder="stratum+tcp://pool.example.com:3333" required>
        @error('pool_url') <p class="error">{{ $message }}</p> @enderror

        <label for="worker_name">Worker name</label>
        <input id="worker_name" type="text" name="worker_name" value="{{ old('worker_name') }}" maxlength="64" placeholder="rig01" required>
        @error('worker_name') <p class="error">{{ $message }}</p> @enderror

        <div class="actions">
            <button type="submit">Save miner</button>
            <a class="btn btn-light" href="{{ route('miners.index') }}">Cancel</a>
        </div>
    </form>
</div>
@endsection

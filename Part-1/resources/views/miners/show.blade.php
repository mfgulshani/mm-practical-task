@extends('layouts.app', ['title' => $miner->name])

@section('content')
<p><a href="{{ route('miners.index') }}">← All miners</a></p>

<div class="card">
    <h1>{{ $miner->name }}</h1>
    <div class="grid">
        <div><span class="hint">IP address</span><br><code>{{ $miner->ip_address }}</code></div>
        <div><span class="hint">Worker</span><br>{{ $miner->worker_name }}</div>
        <div><span class="hint">Current pool</span><br><code>{{ $miner->pool_url }}</code></div>
    </div>
</div>

<div class="card">
    <h2>Change pool URL</h2>
    <form method="POST" action="{{ route('miners.pool.update', $miner) }}">
        @csrf
        @method('PATCH')
        <label for="pool_url">New pool URL</label>
        <input id="pool_url" type="text" name="pool_url" value="{{ old('pool_url', $miner->pool_url) }}" required>
        <p class="hint">Must start with <code>stratum+tcp://</code> or <code>stratum+ssl://</code> and include a port.</p>
        @error('pool_url') <p class="error">{{ $message }}</p> @enderror
        <div class="actions"><button type="submit">Update pool</button></div>
    </form>
</div>

<div class="card">
    <h2>Pool change audit log</h2>
    @if ($changes->isEmpty())
        <p class="hint">No pool changes recorded yet.</p>
    @else
        <table>
            <thead><tr><th>When (UTC)</th><th>User</th><th>Old</th><th>New</th><th>IP</th></tr></thead>
            <tbody>
            @foreach ($changes as $change)
                <tr>
                    <td>{{ $change->created_at->format('Y-m-d H:i:s') }}</td>
                    <td>{{ $change->user->name }}</td>
                    <td><code>{{ $change->old_pool_url }}</code></td>
                    <td><code>{{ $change->new_pool_url }}</code></td>
                    <td><code>{{ $change->ip_address }}</code></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection

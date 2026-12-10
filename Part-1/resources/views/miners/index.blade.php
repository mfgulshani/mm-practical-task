@extends('layouts.app', ['title' => 'Miners'])

@section('content')
<div class="actions" style="justify-content:space-between;margin:0 0 1rem">
    <h1 style="margin:0">My miners</h1>
    <a class="btn" href="{{ route('miners.create') }}">Add miner</a>
</div>

<div class="card">
    @if ($miners->isEmpty())
        <p class="hint">No miners yet. Add your first one.</p>
    @else
        <table>
            <thead><tr><th>Name</th><th>IP address</th><th>Pool</th><th>Worker</th></tr></thead>
            <tbody>
            @foreach ($miners as $miner)
                <tr>
                    <td><a href="{{ route('miners.show', $miner) }}">{{ $miner->name }}</a></td>
                    <td><code>{{ $miner->ip_address }}</code></td>
                    <td><code>{{ $miner->pool_url }}</code></td>
                    <td>{{ $miner->worker_name }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        {{ $miners->links() }}
    @endif
</div>
@endsection

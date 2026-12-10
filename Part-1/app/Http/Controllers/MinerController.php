<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMinerRequest;
use App\Models\Miner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class MinerController extends Controller
{
    public function index(Request $request): View
    {
        // Only ever query through the relationship: other users' miners are never loaded.
        $miners = $request->user()->miners()->latest()->paginate(20);

        return view('miners.index', compact('miners'));
    }

    public function create(): View
    {
        return view('miners.create');
    }

    public function store(StoreMinerRequest $request): RedirectResponse
    {
        $miner = $request->user()->miners()->create($request->validated());

        return redirect()->route('miners.show', $miner)->with('status', 'Miner added.');
    }

    public function show(Miner $miner): View
    {
        Gate::authorize('view', $miner);

        $changes = $miner->poolChanges()->with('user:id,name')->limit(50)->get();

        return view('miners.show', compact('miner', 'changes'));
    }
}

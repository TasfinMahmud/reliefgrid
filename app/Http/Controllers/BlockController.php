<?php

namespace App\Http\Controllers;

use App\Http\Requests\Setup\BlockRequest;
use App\Models\Block;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class BlockController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', Block::class);

        $blocks = Block::withCount(['households', 'evacuationSites', 'incidents'])->orderBy('code')->get();

        return view('blocks.index', ['blocks' => $blocks]);
    }

    public function create(): View
    {
        $this->authorize('create', Block::class);

        return view('blocks.form', ['block' => new Block]);
    }

    public function store(BlockRequest $request): RedirectResponse
    {
        $this->authorize('create', Block::class);
        $block = Block::create($this->validated($request));

        return redirect()->route('blocks.index')->with('success', "Block {$block->code} created.");
    }

    public function edit(Block $block): View
    {
        $this->authorize('update', $block);

        return view('blocks.form', ['block' => $block]);
    }

    public function update(BlockRequest $request, Block $block): RedirectResponse
    {
        $this->authorize('update', $block);
        $block->update($this->validated($request, $block));

        return redirect()->route('blocks.index')->with('success', "Block {$block->code} updated.");
    }

    /** @return array<string,mixed> */
    private function validated(BlockRequest $request, ?Block $block = null): array
    {
        return $request->validated();
    }
}

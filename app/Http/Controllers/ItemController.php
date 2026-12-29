<?php

namespace App\Http\Controllers;

use App\Http\Requests\Setup\ItemRequest;
use App\Models\Item;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ItemController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', Item::class);

        return view('items.index', ['items' => Item::orderBy('category')->orderBy('name')->get()]);
    }

    public function create(): View
    {
        $this->authorize('create', Item::class);

        return view('items.form', ['item' => new Item(['is_active' => true])]);
    }

    public function store(ItemRequest $request): RedirectResponse
    {
        $this->authorize('create', Item::class);
        $item = Item::create($this->validated($request));

        return redirect()->route('items.index')->with('success', "Item {$item->name} created.");
    }

    public function edit(Item $item): View
    {
        $this->authorize('update', $item);

        return view('items.form', ['item' => $item]);
    }

    public function update(ItemRequest $request, Item $item): RedirectResponse
    {
        $this->authorize('update', $item);
        $item->update($this->validated($request, $item));

        return redirect()->route('items.index')->with('success', "Item {$item->name} updated.");
    }

    /** @return array<string,mixed> */
    private function validated(ItemRequest $request, ?Item $item = null): array
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}

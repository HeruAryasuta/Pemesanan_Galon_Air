<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProductUnit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductUnitController extends Controller
{
    public function index(Request $request): View
    {
        $showInactive = $request->boolean('include_inactive');
        $units = ProductUnit::query()
            ->withCount('products')
            ->when(! $showInactive, fn ($query) => $query->where('is_active', true))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('admin.product-units.index', compact('units', 'showInactive'));
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('product_units', 'name')],
        ]);

        ProductUnit::create([...$validated, 'is_active' => true]);

        return redirect()->route('admin.product-units.index')
            ->with('success', 'Satuan berhasil ditambahkan.');
    }

    public function toggleActive(ProductUnit $productUnit): RedirectResponse
    {
        if ($productUnit->is_active && ProductUnit::query()->where('is_active', true)->count() <= 1) {
            return back()->with('error', 'Minimal harus ada satu satuan aktif.');
        }

        $productUnit->update(['is_active' => ! $productUnit->is_active]);

        return back()->with('success', $productUnit->is_active
            ? 'Satuan berhasil diaktifkan.'
            : 'Satuan berhasil dinonaktifkan.');
    }
}

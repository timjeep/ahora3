<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveCurrencyRequest;
use App\Models\Currency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminCurrencyController extends Controller
{
    public function currencyList(Request $request): Response
    {
        $this->ensureAdmin($request);

        return Inertia::render('admin/currency/List');
    }

    public function currencyData(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);

        $query = Currency::query()->select(['id', 'name', 'symbol']);
        $total = (clone $query)->count();

        if ($request->filled('name')) {
            $query->where('name', 'like', '%'.$request->string('name').'%');
        }

        $filtered = (clone $query)->count();
        $sortBy = in_array($request->input('sortBy'), ['name', 'symbol'], true)
            ? $request->input('sortBy')
            : 'name';
        $request->merge([
            'sortBy' => $sortBy,
            'sortOrder' => $request->input('sortOrder') === 'desc' ? 'desc' : 'asc',
        ]);
        $this->orderBy($query, $request);

        return response()->json([
            'data' => $query->get(),
            'pagination' => $this->paginate($query, $request, $total, $filtered),
        ]);
    }

    public function currencyNew(Request $request): Response
    {
        $this->ensureAdmin($request);

        return Inertia::render('admin/currency/Edit', [
            'currency' => null,
        ]);
    }

    public function currencyCreate(SaveCurrencyRequest $request): RedirectResponse
    {
        $this->ensureAdmin($request);
        $currency = Currency::query()->create($request->currencyAttributes());

        return redirect()->route('admin.currency.edit', $currency)->with('success', 'Currency saved.');
    }

    public function currencyEdit(Request $request, Currency $currency): Response
    {
        $this->ensureAdmin($request);

        return Inertia::render('admin/currency/Edit', [
            'currency' => [
                'id' => $currency->id,
                'name' => $currency->name,
                'symbol' => $currency->symbol,
            ],
        ]);
    }

    public function currencyUpdate(SaveCurrencyRequest $request, Currency $currency): RedirectResponse
    {
        $this->ensureAdmin($request);
        $currency->update($request->currencyAttributes());

        return redirect()->route('admin.currency.edit', $currency)->with('success', 'Currency saved.');
    }

    public function currencyDelete(Request $request, Currency $currency): RedirectResponse
    {
        $this->ensureAdmin($request);
        $currency->delete();

        return redirect()->route('admin.currency.list')->with('success', 'Currency deleted.');
    }

    private function ensureAdmin(Request $request): void
    {
        if (! $request->user()?->isSuperAdmin()) {
            abort(401);
        }
    }
}

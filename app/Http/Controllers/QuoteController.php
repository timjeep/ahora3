<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RequiresOrganization;
use App\Http\Requests\SaveQuoteRequest;
use App\Models\Contractor;
use App\Models\Quote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class QuoteController extends Controller
{
    use RequiresOrganization;

    public function quoteList(Request $request): Response
    {
        $request->user()->checkPermission('quote.view');

        return Inertia::render('quote/List', [
            'quotes' => $this->visible()->with(['client:id,name', 'site:id,name'])->latest()->get(),
            'canEdit' => $request->user()->currentRoleable instanceof Contractor && $request->user()->hasPermission('quote.edit'),
        ]);
    }

    public function quoteNew(Request $request): Response
    {
        $request->user()->checkPermission('quote.edit');

        return Inertia::render('quote/Edit', [
            'quote' => null,
            ...$this->options(),
        ]);
    }

    public function quoteCreate(SaveQuoteRequest $request): RedirectResponse
    {
        $quote = $this->contractor()->quotes()->create($request->validated());

        return redirect()->route('quote.edit', $quote)->with('success', 'Quote saved.');
    }

    public function quoteEdit(Request $request, Quote $quote): Response
    {
        $request->user()->checkPermission('quote.view');
        $this->assertVisible($quote);

        return Inertia::render('quote/Edit', [
            'quote' => $quote,
            'canEdit' => $request->user()->currentRoleable instanceof Contractor && $request->user()->hasPermission('quote.edit'),
            ...$this->options(),
        ]);
    }

    public function quoteUpdate(SaveQuoteRequest $request, Quote $quote): RedirectResponse
    {
        $this->assertOwned($quote);
        $quote->update($request->validated());

        return redirect()->route('quote.edit', $quote)->with('success', 'Quote saved.');
    }

    public function quoteDelete(Request $request, Quote $quote): RedirectResponse
    {
        $request->user()->checkPermission('quote.edit');
        $this->assertOwned($quote);
        $quote->delete();

        return redirect()->route('quote.list')->with('success', 'Quote deleted.');
    }

    private function visible()
    {
        $roleable = $this->organization();

        if ($roleable instanceof Contractor) {
            return $roleable->quotes();
        }

        return Quote::query()->where('client_id', $roleable->id);
    }

    private function assertVisible(Quote $quote): void
    {
        $roleable = $this->organization();
        $visible = $roleable instanceof Contractor
            ? $quote->contractor_id === $roleable->id
            : $quote->client_id === $roleable->id;

        if (! $visible) {
            abort(404);
        }
    }

    private function assertOwned(Quote $quote): void
    {
        if ($quote->contractor_id !== $this->contractor()->id) {
            abort(404);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function options(): array
    {
        $roleable = request()->user()->currentRoleable;

        if (! $roleable instanceof Contractor) {
            return [
                'clients' => [],
                'sites' => [],
                'jobs' => [],
                'statuses' => Quote::STATUSES,
            ];
        }

        return [
            'clients' => $roleable->clients()->orderBy('name')->get(['clients.id', 'clients.name']),
            'sites' => $roleable->sites()->orderBy('name')->get(['id', 'name']),
            'jobs' => $roleable->fieldJobs()->latest()->get(['id', 'name']),
            'statuses' => Quote::STATUSES,
        ];
    }
}

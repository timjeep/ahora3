<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RequiresOrganization;
use App\Http\Requests\SaveInvoiceRequest;
use App\Models\Contractor;
use App\Models\Invoice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    use RequiresOrganization;

    public function invoiceList(Request $request): Response
    {
        $request->user()->checkPermission('invoice.view');

        return Inertia::render('invoice/List');
    }

    public function invoiceData(Request $request): JsonResponse
    {
        $request->user()->checkPermission('invoice.view');

        $query = $this->visible()->with(['client:id,name', 'quote:id,number']);
        $total = (clone $query)->count();

        if ($request->filled('name')) {
            $search = '%'.$request->string('name').'%';
            $query->where(function ($query) use ($search): void {
                $query->where('invoices.number', 'like', $search)
                    ->orWhereHas('client', fn ($client) => $client->where('name', 'like', $search));
            });
        }

        $filtered = (clone $query)->count();

        $sortBy = in_array($request->input('sortBy'), ['number', 'amount', 'status'], true)
            ? $request->input('sortBy')
            : 'number';
        $request->merge([
            'sortBy' => 'invoices.'.$sortBy,
            'sortOrder' => $request->input('sortOrder') === 'desc' ? 'desc' : 'asc',
        ]);
        $this->orderBy($query, $request);

        return response()->json([
            'data' => $query->get(),
            'pagination' => $this->paginate($query, $request, $total, $filtered),
        ]);
    }

    public function invoiceEdit(Request $request, Invoice $invoice): Response
    {
        $request->user()->checkPermission('invoice.view');
        $this->assertVisible($invoice);

        return Inertia::render('invoice/Edit', [
            'invoice' => $invoice,
            'canEdit' => $request->user()->currentRoleable instanceof Contractor && $request->user()->hasPermission('invoice.edit'),
            ...$this->options(),
        ]);
    }

    public function invoiceUpdate(SaveInvoiceRequest $request, Invoice $invoice): RedirectResponse
    {
        $this->assertOwned($invoice);
        $invoice->update($request->validated());

        return redirect()->route('invoice.edit', $invoice)->with('success', 'Invoice saved.');
    }

    public function invoiceDelete(Request $request, Invoice $invoice): RedirectResponse
    {
        $request->user()->checkPermission('invoice.edit');
        $this->assertOwned($invoice);
        $invoice->delete();

        return redirect()->route('invoice.list')->with('success', 'Invoice deleted.');
    }

    private function visible()
    {
        $roleable = $this->organization();

        if ($roleable instanceof Contractor) {
            return $roleable->invoices();
        }

        return Invoice::query()->where('client_id', $roleable->id);
    }

    private function assertVisible(Invoice $invoice): void
    {
        $roleable = $this->organization();
        $visible = $roleable instanceof Contractor
            ? $invoice->contractor_id === $roleable->id
            : $invoice->client_id === $roleable->id;

        if (! $visible) {
            abort(404);
        }
    }

    private function assertOwned(Invoice $invoice): void
    {
        if ($invoice->contractor_id !== $this->contractor()->id) {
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
                'quotes' => [],
                'statuses' => Invoice::STATUSES,
            ];
        }

        return [
            'clients' => $roleable->clients()->orderBy('name')->get(['clients.id', 'clients.name']),
            'quotes' => $roleable->quotes()->latest()->get(['id', 'number']),
            'statuses' => Invoice::STATUSES,
        ];
    }
}

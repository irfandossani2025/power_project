<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesCompany;
use App\Models\Company;
use App\Models\DeliveryNote;
use App\Models\Invoice;
use App\Models\Quotation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeliveryNoteController extends Controller
{
    use ResolvesCompany;

    public function index()
    {
        $company = $this->company();

        return view('delivery-notes.index', ['company' => $company, 'notes' => DeliveryNote::where('company_id', $company->id)->with('quotation.customer')->latest()->paginate(20)]);
    }

    public function create(Quotation $quotation)
    {
        $company = $this->company();
        abort_unless($quotation->company_id === $company->id, 404);
        if ($existing = DeliveryNote::where('company_id', $company->id)->where('quotation_id', $quotation->id)->first()) {
            return redirect()->route('delivery-notes.show', $existing);
        }
        abort_unless($quotation->status === 'accepted', 422, 'Only accepted quotations can be delivered.');

        return view('delivery-notes.create', ['company' => $company, 'quotation' => $quotation->load('items', 'customer')]);
    }

    public function store(Request $request, Quotation $quotation)
    {
        $company = $this->company();
        abort_unless($quotation->company_id === $company->id, 404);
        $data = $request->validate(['delivery_date' => 'required|date', 'address' => 'required|string', 'recipient' => 'required|string|max:255', 'full_delivery' => 'accepted']);
        $note = DB::transaction(function () use ($company, $quotation, $data) {
            Company::whereKey($company->id)->lockForUpdate()->firstOrFail();
            $quote = Quotation::where('company_id', $company->id)->whereKey($quotation->id)->lockForUpdate()->firstOrFail();
            if ($existing = DeliveryNote::where('company_id', $company->id)->where('quotation_id', $quote->id)->first()) {
                return $existing;
            }
            abort_unless($quote->status === 'accepted', 422, 'Only accepted quotations can be delivered.');
            $items = $quote->items()->get(['description', 'quantity', 'unit'])->toArray();
            abort_if(empty($items), 422, 'The quotation has no items.');

            return DeliveryNote::create(['company_id' => $company->id, 'quotation_id' => $quote->id, 'number' => 'DN-'.now()->format('Y').'-'.str_pad((string) $quote->id, 6, '0', STR_PAD_LEFT), 'delivery_date' => $data['delivery_date'], 'address' => $data['address'], 'recipient' => $data['recipient'], 'items' => $items]);
        });

        return redirect()->route('delivery-notes.show', $note);
    }

    public function show(DeliveryNote $deliveryNote)
    {
        $company = $this->company();
        abort_unless($deliveryNote->company_id === $company->id, 404);

        return view('delivery-notes.show', ['company' => $company, 'note' => $deliveryNote->load('quotation.customer'), 'invoice' => Invoice::where('company_id', $company->id)->where('quotation_id', $deliveryNote->quotation_id)->first()]);
    }
}

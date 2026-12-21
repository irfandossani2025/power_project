<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesCompany;
use App\Models\Customer;
use App\Models\DeliveryNote;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\SalesLead;
use App\Services\SalesPipeline;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuotationController extends Controller
{
    use ResolvesCompany;

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $company = $this->company();

        $query = Quotation::where('company_id', $company->id)->with('customer');
        if (in_array($request->input('stage'), ['draft', 'sent', 'delivery', 'invoice'], true)) {
            $query->whereIn('id', app(SalesPipeline::class)->stages($company->id)[$request->input('stage')]);
        }

        return view('quotations.index', compact('company'), ['quotations' => $query->latest('quotation_date')->paginate(12)->withQueryString()]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        $lead = $request->filled('lead') ? SalesLead::where('company_id', $this->company()->id)->findOrFail($request->input('lead')) : null;
        if ($lead && ! $lead->customer_id && ! ($request->boolean('new_customer') && $request->session()->get('new_customer_for_lead.'.$lead->id))) {
            return redirect()->route('leads.quotation.prepare', $lead);
        }

        $form = $this->formData(new Quotation(['quotation_date' => now(), 'valid_until' => now()->addDays(30), 'status' => 'draft', 'customer_id' => $lead?->customer_id, 'sales_lead_id' => $lead?->id, 'notes' => $lead ? trim(($lead->contact_name ? 'Contact: '.$lead->contact_name."\n" : '').$lead->enquiry) : null]));
        $form['newLeadCustomer'] = $lead && ! $lead->customer_id && $request->boolean('new_customer');
        $form['leadCompanyName'] = $lead?->company_name;
        return view('quotations.form', $form);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $quotation = DB::transaction(function () use ($request) {
            $company = $this->company();
            if ($request->boolean('create_lead_customer')) {
                $lead = SalesLead::where('company_id', $company->id)->whereKey($request->input('sales_lead_id'))->lockForUpdate()->firstOrFail();
                if (! $request->session()->get('new_customer_for_lead.'.$lead->id)) {
                    throw ValidationException::withMessages(['customer_id' => 'Please confirm the customer for this lead first.']);
                }
                if (! $lead->customer_id) {
                    $customer = Customer::create(['company_id' => $company->id, 'name' => $lead->contact_name ?: $lead->company_name, 'company_name' => $lead->company_name, 'phone' => $lead->phone, 'email' => $lead->email]);
                    $lead->update(['customer_id' => $customer->id]);
                }
                $request->merge(['customer_id' => $lead->customer_id]);
            }
            $data = $this->validated($request);
            $data['status'] = 'draft';
            $quotation = new Quotation($data);
            if ($request->filled('sales_lead_id')) {
                $lead = SalesLead::where('company_id', $company->id)->findOrFail($request->input('sales_lead_id'));
                if ((int) $lead->customer_id !== (int) $quotation->customer_id) {
                    throw ValidationException::withMessages(['customer_id' => 'Select the customer linked to this lead.']);
                }
                $quotation->sales_lead_id = $lead->id;
            }
            $quotation->company_id = $company->id;
            $quotation->quotation_number = $this->nextNumber($company->id);
            $quotation->save();
            $this->saveItems($quotation, $request->input('items', []));

            return $quotation;
        });

        return redirect()->route('quotations.show', $quotation)->with('success', 'Quotation created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Quotation $quotation)
    {
        $this->authorizeQuotation($quotation);

        return view('quotations.show', ['quotation' => $quotation->load('company', 'customer', 'items.product'), 'company' => $this->company(), 'delivery' => DeliveryNote::where('company_id', $quotation->company_id)->where('quotation_id', $quotation->id)->first(), 'invoice' => Invoice::where('company_id', $quotation->company_id)->where('quotation_id', $quotation->id)->first()]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Quotation $quotation)
    {
        $this->authorizeQuotation($quotation);
        $this->ensureCanChange($quotation);

        return view('quotations.form', $this->formData($quotation->load('items')));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Quotation $quotation)
    {
        $this->authorizeQuotation($quotation);
        DB::transaction(function () use ($request, $quotation) {
            $quotation = Quotation::where('company_id', $this->company()->id)->whereKey($quotation->id)->lockForUpdate()->firstOrFail();
            $this->ensureCanChange($quotation);
            $data = $this->validated($request);
            $data['status'] = 'draft';
            $quotation->update($data);
            $quotation->items()->delete();
            $this->saveItems($quotation, $request->input('items', []));
        });

        return redirect()->route('quotations.show', $quotation)->with('success', 'Quotation updated successfully.');
    }

    public function transition(Request $request, Quotation $quotation)
    {
        $company = $this->company();
        abort_unless($quotation->company_id === $company->id, 404);
        $data = $request->validate(['action' => 'required|in:sent,accepted']);
        DB::transaction(function () use ($quotation, $company, $data) {
            $quote = Quotation::where('company_id', $company->id)->whereKey($quotation->id)->lockForUpdate()->firstOrFail();
            $expected = $data['action'] === 'sent' ? 'draft' : 'sent';
            abort_unless($quote->status === $expected, 422, 'This quotation cannot make that transition.');
            abort_if($quote->valid_until && $quote->valid_until->lt(today()), 422, 'This quotation has expired.');
            $quote->update(['status' => $data['action']]);
        });

        return redirect()->route('quotations.show', $quotation)->with('success', 'Quotation status updated.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Quotation $quotation)
    {
        $this->authorizeQuotation($quotation);
        $this->ensureCanChange($quotation);
        $quotation->delete();

        return redirect()->route('quotations.index')->with('success', 'Quotation removed.');
    }

    private function formData(Quotation $quotation): array
    {
        $company = $this->company();

        return [
            'quotation' => $quotation,
            'company' => $company,
            'customers' => Customer::where('company_id', $company->id)->where('is_active', true)->orderBy('name')->get(),
            'products' => Product::where('company_id', $company->id)->where('is_active', true)->orderBy('name')->get(),
            'projects' => Project::where('company_id', $company->id)->whereNotIn('status', ['completed', 'cancelled'])->orderBy('name')->get(),
            'quoteItems' => $quotation->items->map(fn ($item) => [
                'product_id' => $item->product_id,
                'description' => $item->description,
                'quantity' => $item->quantity,
                'unit' => $item->unit,
                'unit_price' => $item->unit_price,
                'discount_percentage' => $item->discount_percentage,
                'vat_rate' => $item->vat_rate,
            ])->values()->all(),
        ];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate(['customer_id' => 'required|integer', 'project_id' => 'nullable|integer', 'quotation_date' => 'required|date', 'valid_until' => 'nullable|date|after_or_equal:quotation_date', 'status' => 'required|in:draft,sent,accepted,rejected,expired', 'notes' => 'nullable|string', 'terms' => 'nullable|string', 'items' => 'required|array|min:1', 'items.*.description' => 'required|string|max:191', 'items.*.quantity' => 'required|numeric|gt:0', 'items.*.unit' => 'required|string|max:20', 'items.*.unit_price' => 'required|numeric|min:0', 'items.*.discount_percentage' => 'nullable|numeric|min:0|max:100', 'items.*.vat_rate' => 'nullable|numeric|min:0|max:100', 'items.*.product_id' => 'nullable|integer']);
        $company = $this->company();
        if (! Customer::where('company_id', $company->id)->whereKey($data['customer_id'])->exists()) {
            throw ValidationException::withMessages(['customer_id' => 'Please select a customer from this business.']);
        }
        if (! empty($data['project_id']) && ! Project::where('company_id', $company->id)->where('customer_id', $data['customer_id'])->whereKey($data['project_id'])->exists()) {
            throw ValidationException::withMessages(['project_id' => 'Please select a project for the selected customer.']);
        }
        $productIds = collect($data['items'])->pluck('product_id')->filter()->unique();
        if ($productIds->isNotEmpty() && Product::where('company_id', $company->id)->whereIn('id', $productIds)->count() !== $productIds->count()) {
            throw ValidationException::withMessages(['items' => 'Every selected item must belong to this business.']);
        }

        return $data;
    }

    private function saveItems(Quotation $quotation, array $items): void
    {
        $subtotal = $discountTotal = $vatTotal = 0;
        foreach ($items as $order => $item) {
            $quantity = (float) $item['quantity'];
            $price = (float) $item['unit_price'];
            $discount = (float) ($item['discount_percentage'] ?? 0);
            $vatRate = (float) ($item['vat_rate'] ?? 5);
            $gross = $quantity * $price;
            $discountAmount = $gross * ($discount / 100);
            $lineSubtotal = $gross - $discountAmount;
            $lineVat = $lineSubtotal * ($vatRate / 100);
            $quotation->items()->create(['product_id' => $item['product_id'] ?: null, 'sort_order' => $order, 'description' => $item['description'], 'quantity' => $quantity, 'unit' => $item['unit'], 'unit_price' => $price, 'discount_percentage' => $discount, 'vat_rate' => $vatRate, 'line_subtotal' => $lineSubtotal, 'line_vat' => $lineVat, 'line_total' => $lineSubtotal + $lineVat]);
            $subtotal += $gross;
            $discountTotal += $discountAmount;
            $vatTotal += $lineVat;
        }
        $quotation->update(['subtotal' => $subtotal, 'discount_total' => $discountTotal, 'vat_total' => $vatTotal, 'total' => $subtotal - $discountTotal + $vatTotal]);
    }

    private function nextNumber(int $companyId): string
    {
        return 'QT-'.now()->format('Y').'-'.str_pad((string) (Quotation::where('company_id', $companyId)->count() + 1), 4, '0', STR_PAD_LEFT);
    }

    private function authorizeQuotation(Quotation $quotation): void
    {
        abort_unless($quotation->company_id === $this->company()->id, 404);
    }

    private function ensureCanChange(Quotation $quotation): void
    {
        if ($quotation->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Only draft quotations can be changed.']);
        }
    }
}

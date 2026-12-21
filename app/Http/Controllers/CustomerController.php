<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesCompany;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Quotation;
use App\Models\SalesLead;
use App\Models\DeliveryNote;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerController extends Controller
{
    use ResolvesCompany;

    public function index()
    {
        $company = $this->company();
        return view('customers.index', compact('company'), ['customers' => Customer::where('company_id', $company->id)->latest()->paginate(12)]);
    }

    public function show(Customer $customer)
    {
        $this->authorizeCustomer($customer);
        $company = $this->company();
        $quotations = Quotation::where('company_id', $company->id)->where('customer_id', $customer->id)->latest('quotation_date')->get();
        $invoices = Invoice::where('company_id', $company->id)->where('customer_id', $customer->id)->latest('invoice_date')->get();
        $leads = SalesLead::where('company_id', $company->id)->where('customer_id', $customer->id)->latest()->get();
        $deliveries = DeliveryNote::where('company_id', $company->id)->whereIn('quotation_id', $quotations->pluck('id'))->latest('delivery_date')->get();
        $balance = $invoices->whereIn('status', ['issued', 'partially_paid', 'overdue'])->sum('balance_due');
        return view('customers.show', compact('company', 'customer', 'quotations', 'invoices', 'leads', 'deliveries', 'balance'));
    }

    public function create() { return view('customers.form', ['customer' => new Customer, 'company' => $this->company()]); }

    public function store(Request $request)
    {
        DB::transaction(function () use ($request) {
            $data = $this->validated($request);
            $contacts = $data['contacts'] ?? []; unset($data['contacts']);
            $customer = new Customer($data); $customer->company_id = $this->company()->id; $customer->save();
            foreach ($contacts as $contact) { if (! empty($contact['name'])) $customer->contacts()->create($contact + ['company_id' => $customer->company_id]); }
        });
        return redirect()->route('customers.index')->with('success', 'Customer saved successfully.');
    }

    public function edit(Customer $customer) { $this->authorizeCustomer($customer); return view('customers.form', ['customer' => $customer, 'company' => $this->company()]); }
    public function update(Request $request, Customer $customer) { $this->authorizeCustomer($customer); DB::transaction(function () use ($request, $customer) { $data = $this->validated($request); $contacts = $data['contacts'] ?? []; unset($data['contacts']); $customer->update($data); $customer->contacts()->where('company_id', $customer->company_id)->delete(); foreach ($contacts as $contact) { if (! empty($contact['name'])) $customer->contacts()->create($contact + ['company_id' => $customer->company_id]); } }); return redirect()->route('customers.show', $customer)->with('success', 'Customer updated successfully.'); }
    public function destroy(Customer $customer) { $this->authorizeCustomer($customer); $customer->delete(); return redirect()->route('customers.index')->with('success', 'Customer removed.'); }

    private function validated(Request $request): array { return $request->validate(['name' => 'required|string|max:191', 'company_name' => 'nullable|string|max:191', 'email' => 'nullable|email|max:191', 'phone' => 'nullable|string|max:32', 'vat_number' => 'nullable|string|max:32', 'billing_address' => 'nullable|string', 'payment_terms_days' => 'required|integer|min:0|max:365', 'credit_limit' => 'nullable|numeric|min:0', 'is_active' => 'boolean', 'notes' => 'nullable|string', 'contacts' => 'nullable|array|max:20', 'contacts.*.name' => 'nullable|required_with:contacts.*.email,contacts.*.phone|string|max:191', 'contacts.*.email' => 'nullable|email|max:191', 'contacts.*.phone' => 'nullable|string|max:32']); }
    private function authorizeCustomer(Customer $customer): void { abort_unless($customer->company_id === $this->company()->id, 404); }
}

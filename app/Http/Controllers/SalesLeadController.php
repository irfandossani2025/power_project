<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesCompany;
use App\Models\Customer;
use App\Models\SalesLead;
use App\Services\SalesPipeline;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SalesLeadController extends Controller
{
    use ResolvesCompany;

    public function index(Request $request)
    {
        $company = $this->company();

        $query = SalesLead::where('company_id', $company->id);
        if ($request->input('stage') === 'open') {
            $query->whereIn('id', app(SalesPipeline::class)->stages($company->id)['leads']);
        }

        return view('leads.index', ['company' => $company, 'leads' => $query->latest()->paginate(20)->withQueryString()]);
    }

    public function create()
    {
        $company = $this->company();

        return view('leads.create', ['company' => $company, 'customers' => Customer::where('company_id', $company->id)->orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        $company = $this->company();
        $data = $request->validate(['company_name' => 'required|string|max:255', 'enquiry' => 'required|string', 'contact_name' => 'nullable|string|max:255', 'phone' => 'nullable|string|max:32', 'email' => 'nullable|email|max:255', 'follow_up_date' => 'nullable|date', 'customer_id' => ['nullable', Rule::exists('customers', 'id')->where('company_id', $company->id)]]);
        $lead = SalesLead::create($data + ['company_id' => $company->id]);

        return redirect()->route('leads.show', $lead)->with('success', 'Lead created.');
    }

    public function show(SalesLead $lead)
    {
        $company = $this->company();
        abort_unless($lead->company_id === $company->id, 404);

        return view('leads.show', ['company' => $company, 'lead' => $lead->load('customer'), 'quotations' => \App\Models\Quotation::where('company_id', $company->id)->where('sales_lead_id', $lead->id)->latest()->get()]);
    }

    public function prepareQuotation(SalesLead $lead)
    {
        $company = $this->company();
        abort_unless($lead->company_id === $company->id, 404);
        $customers = Customer::where('company_id', $company->id)->where('is_active', true)->orderBy('name')->get();
        $matches = $customers->filter(fn ($customer) => str_contains(mb_strtolower($customer->company_name ?: $customer->name), mb_strtolower($lead->company_name)) || str_contains(mb_strtolower($lead->company_name), mb_strtolower($customer->company_name ?: $customer->name)));

        return view('leads.quotation', compact('company', 'lead', 'customers', 'matches'));
    }

    public function chooseCustomer(Request $request, SalesLead $lead)
    {
        $company = $this->company();
        abort_unless($lead->company_id === $company->id, 404);
        $data = $request->validate(['choice' => 'required|in:existing,new', 'customer_id' => ['required_if:choice,existing', 'nullable', Rule::exists('customers', 'id')->where('company_id', $company->id)], 'confirm_new' => $request->input('choice') === 'new' ? 'required|accepted' : 'nullable']);
        if ($data['choice'] === 'new') {
            $request->session()->put('new_customer_for_lead.'.$lead->id, true);
            return redirect()->route('quotations.create', ['lead' => $lead->id, 'new_customer' => 1]);
        }
        DB::transaction(function () use ($lead, $company, $data) {
            $lead = SalesLead::where('company_id', $company->id)->whereKey($lead->id)->lockForUpdate()->firstOrFail();
            if ($data['choice'] === 'new' && ! $lead->customer_id) {
                $customer = Customer::create(['company_id' => $company->id, 'name' => $lead->company_name, 'company_name' => $lead->company_name, 'phone' => $lead->phone, 'email' => $lead->email]);
                $lead->update(['customer_id' => $customer->id]);
            } elseif ($data['choice'] === 'existing') {
                $lead->update(['customer_id' => $data['customer_id']]);
            }
        });

        return redirect()->route('quotations.create', ['lead' => $lead->id]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesCompany;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\PurchaseBill;
use App\Models\Quotation;
use App\Models\SalesLead;
use App\Models\Vehicle;
use App\Services\SalesPipeline;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    use ResolvesCompany;

    public function __invoke(Request $request)
    {
        $company = $this->company();
        $today = now('Asia/Muscat')->startOfDay();
        $period = in_array($request->input('period'), ['month', 'last_month', 'last_90'], true) ? $request->input('period') : 'month';
        $start = match ($period) {
            'last_month' => $today->copy()->subMonthNoOverflow()->startOfMonth(), 'last_90' => $today->copy()->subDays(89), default => $today->copy()->startOfMonth()
        };
        $end = $period === 'last_month' ? $today->copy()->subMonthNoOverflow()->endOfMonth() : $today->copy();
        $leads = SalesLead::where('company_id', $company->id)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('quotations')->whereColumn('quotations.sales_lead_id', 'sales_leads.id'));
        $quotations = Quotation::where('company_id', $company->id)->with('customer')->latest('quotation_date');
        $monthTotal = (clone $quotations)->whereBetween('quotation_date', [now()->startOfMonth(), now()->endOfMonth()])->sum('total');
        $openTotal = (clone $quotations)->whereIn('status', ['draft', 'sent'])->sum('total');
        $invoices = Invoice::where('company_id', $company->id)->whereNotIn('status', ['draft', 'void']);
        $waitingDelivery = (clone $quotations)->where('status', 'accepted')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('delivery_notes')->whereColumn('delivery_notes.quotation_id', 'quotations.id'));
        $waitingInvoice = (clone $quotations)->where('status', 'accepted')->whereExists(fn ($q) => $q->selectRaw('1')->from('delivery_notes')->whereColumn('delivery_notes.quotation_id', 'quotations.id'))->whereNotExists(fn ($q) => $q->selectRaw('1')->from('invoices')->whereColumn('invoices.quotation_id', 'quotations.id'));
        $stages = app(SalesPipeline::class)->stages($company->id);
        $pipeline = ['Open leads' => count($stages['leads']), 'Draft quotations' => count($stages['draft']), 'Awaiting acceptance' => count($stages['sent']), 'Awaiting delivery' => count($stages['delivery']), 'Awaiting invoice' => count($stages['invoice'])];
        $monthly = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = $today->copy()->startOfMonth()->subMonths($i);
            $monthly[] = ['label' => $month->format('M Y'), 'month' => $month->format('Y-m'), 'total' => (float) (clone $invoices)->whereBetween('invoice_date', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])->sum('total')];
        }
        $bills = PurchaseBill::where('company_id', $company->id)->whereNotIn('status', ['draft', 'void']);
        $lowStock = Product::where('company_id', $company->id)->where('type', 'product')->where('reorder_level', '>', 0)->withSum('stockMovements as stock_on_hand', 'quantity')->get()->filter(fn ($product) => (float) ($product->stock_on_hand ?? 0) <= (float) $product->reorder_level);
        $complianceAlerts = collect();
        $addAlerts = function ($records, array $fields, string $group, string $route) use (&$complianceAlerts) {
            foreach ($records as $record) {
                foreach ($fields as $field => $label) {
                    if ($record->{$field} && $record->{$field}->lte(today()->addDays(60))) {
                        $complianceAlerts->push(['group' => $group, 'record' => $record->full_name ?? $record->vehicle_number, 'label' => $label, 'date' => $record->{$field}, 'url' => route($route, $record)]);
                    }
                }
            }
        };
        if (in_array($request->user()->role, ['admin', 'accountant'])) {
            $addAlerts(Employee::where('company_id', $company->id)->where('is_active', true)->get(), ['visa_expiry_date' => 'Visa', 'resident_card_expiry_date' => 'Resident card', 'passport_expiry_date' => 'Passport', 'omani_id_expiry_date' => 'Omani ID card'], 'Employee', 'employees.edit');
        }
        if (in_array($request->user()->role, ['admin', 'accountant', 'inventory'])) {
            $addAlerts(Vehicle::where('company_id', $company->id)->where('is_active', true)->get(), ['mulkiya_expiry_date' => 'Mulkiya', 'insurance_expiry_date' => 'Insurance', 'inspection_expiry_date' => 'Inspection'], 'Vehicle', 'vehicles.edit');
        }

        return view('dashboard', [
            'recentLeads' => SalesLead::where('company_id', $company->id)->latest()->limit(5)->get(),
            'pipeline' => $pipeline, 'monthly' => $monthly, 'period' => $period, 'start' => $start, 'end' => $end,
            'followUps' => (clone $leads)->whereNotNull('follow_up_date')->whereDate('follow_up_date', '<=', $today->toDateString())->orderBy('follow_up_date')->limit(5)->get(),
            'sentQuotes' => (clone $quotations)->where('status', 'sent')->limit(5)->get(), 'deliveriesDue' => (clone $waitingDelivery)->limit(5)->get(), 'invoicesDue' => (clone $waitingInvoice)->limit(5)->get(),
            'periodSales' => (clone $invoices)->whereBetween('invoice_date', [$start->toDateString(), $end->toDateString()])->sum('total'),
            'company' => $company,
            'monthTotal' => $monthTotal,
            'openTotal' => $openTotal,
            'salesMonth' => (clone $invoices)->whereBetween('invoice_date', [now()->startOfMonth(), now()->endOfMonth()])->sum('total'),
            'receivables' => (clone $invoices)->whereIn('status', ['issued', 'partially_paid', 'overdue'])->sum('balance_due'),
            'payables' => (clone $bills)->whereIn('status', ['received', 'partially_paid'])->sum('balance_due'),
            'lowStock' => $lowStock,
            'recentInvoices' => $invoices->with('customer')->latest('invoice_date')->take(5)->get(),
            'customers' => Customer::where('company_id', $company->id)->where('is_active', true)->count(),
            'products' => Product::where('company_id', $company->id)->where('is_active', true)->count(),
            'recentQuotations' => $quotations->take(6)->get(),
            'complianceAlerts' => $complianceAlerts->sortBy('date')->values(),
        ]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Quotation;
use App\Models\SalesLead;
use App\Models\User;
use App\Services\SalesPipeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_pipeline_counts_multiple_quotes_for_one_lead_once_and_filters_results(): void
    {
        $company = Company::create(['name' => 'Business']);
        $customer = Customer::create(['company_id' => $company->id, 'name' => 'Client']);
        $lead = SalesLead::create(['company_id' => $company->id, 'company_name' => 'Client', 'enquiry' => 'Materials']);
        $draft = Quotation::create(['company_id' => $company->id, 'customer_id' => $customer->id, 'sales_lead_id' => $lead->id, 'quotation_number' => 'QT-DRAFT', 'quotation_date' => now(), 'status' => 'draft']);
        $sent = Quotation::create(['company_id' => $company->id, 'customer_id' => $customer->id, 'sales_lead_id' => $lead->id, 'quotation_number' => 'QT-SENT', 'quotation_date' => now(), 'status' => 'sent']);
        $stages = app(SalesPipeline::class)->stages($company->id);
        $this->assertSame([], $stages['draft']);
        $this->assertSame([$sent->id], $stages['sent']);
        $user = User::factory()->create(['company_id' => $company->id]);
        $this->actingAs($user)->get(route('quotations.index', ['stage' => 'sent']))->assertOk()->assertSee('QT-SENT')->assertDontSee('QT-DRAFT');
        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('stage=sent', false);
    }

    public function test_dashboard_shows_live_sales_and_receivable_metrics(): void
    {
        $company = Company::create(['name' => 'My Business']);
        $customer = Customer::create(['company_id' => $company->id, 'name' => 'Customer']);
        Invoice::create(['company_id' => $company->id, 'customer_id' => $customer->id, 'invoice_number' => 'INV-DASH-1', 'invoice_date' => now(), 'status' => 'issued', 'currency' => 'OMR', 'subtotal' => 100, 'vat_total' => 5, 'total' => 105, 'paid_total' => 0, 'balance_due' => 105]);
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->assertSee('Sales invoiced')->assertSee('Customers owe')->assertSee('OMR 105.000')->assertSee('Recent sales invoices');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\Customer;
use App\Models\DeliveryNote;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\PayrollRun;
use App\Models\Product;
use App\Models\Project;
use App\Models\PurchaseBill;
use App\Models\Quotation;
use App\Models\SalesLead;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AccountingPostingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_unassigned_user_cannot_access_company_data(): void
    {
        Company::create(['name' => 'Private Business']);
        $user = User::factory()->create(['company_id' => null, 'role' => 'admin']);
        foreach (['dashboard', 'leads.index', 'quotations.index', 'delivery-notes.index', 'invoices.index', 'users.index', 'reports.index', 'payroll.index', 'ledger.index'] as $route) {
            $this->actingAs($user)->get(route($route))->assertForbidden();
        }
    }

    public function test_foreign_purchase_payments_and_journal_accounts_are_rejected(): void
    {
        $one = Company::create(['name' => 'Company One']);
        $two = Company::create(['name' => 'Company Two']);
        $admin = User::factory()->create(['company_id' => $one->id, 'role' => 'admin']);
        $supplier = Supplier::create(['company_id' => $two->id, 'name' => 'Private supplier']);
        $bill = PurchaseBill::create(['company_id' => $two->id, 'supplier_id' => $supplier->id, 'bill_number' => 'PRIVATE-BILL', 'bill_date' => now(), 'status' => 'received', 'total' => 100, 'balance_due' => 100]);
        $foreignAccount = Account::create(['company_id' => $two->id, 'code' => '9000', 'name' => 'Private account', 'type' => 'asset']);
        $localAccount = Account::create(['company_id' => $one->id, 'code' => '9001', 'name' => 'Local account', 'type' => 'asset']);
        $this->actingAs($admin)->get(route('purchases.show', $bill))->assertNotFound();
        $this->actingAs($admin)->post(route('purchases.payments.store', $bill), ['payment_date' => now()->toDateString(), 'amount' => 10, 'method' => 'cash'])->assertNotFound();
        $this->actingAs($admin)->get(route('purchases.index'))->assertOk()->assertDontSee('PRIVATE-BILL');
        $this->actingAs($admin)->get(route('ledger.index'))->assertOk()->assertDontSee('Private account');
        $this->actingAs($admin)->post(route('ledger.entries.store'), ['entry_date' => now()->toDateString(), 'lines' => [['account_id' => $localAccount->id, 'debit' => 10], ['account_id' => $foreignAccount->id, 'credit' => 10]]])->assertStatus(422);
        $this->assertDatabaseCount('supplier_payments', 0);
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_automatic_posting_removal_is_scoped_to_its_company(): void
    {
        $one = Company::create(['name' => 'Company One']);
        $two = Company::create(['name' => 'Company Two']);
        $first = JournalEntry::create(['company_id' => $one->id, 'source_type' => 'expense', 'source_id' => 42, 'entry_number' => 'JE-ONE', 'entry_date' => now()]);
        $second = JournalEntry::create(['company_id' => $two->id, 'source_type' => 'expense', 'source_id' => 42, 'entry_number' => 'JE-TWO', 'entry_date' => now()]);
        app(AccountingPostingService::class)->remove($one->id, 'expense', 42);
        $this->assertDatabaseMissing('journal_entries', ['id' => $first->id]);
        $this->assertDatabaseHas('journal_entries', ['id' => $second->id]);
    }

    public function test_foreign_payroll_and_financial_reports_are_isolated(): void
    {
        $one = Company::create(['name' => 'Company One']);
        $two = Company::create(['name' => 'Company Two']);
        $admin = User::factory()->create(['company_id' => $one->id, 'role' => 'admin']);
        $customer = Customer::create(['company_id' => $two->id, 'name' => 'Confidential customer']);
        Invoice::create(['company_id' => $two->id, 'customer_id' => $customer->id, 'invoice_number' => 'INV-PRIVATE-002', 'invoice_date' => now(), 'status' => 'issued', 'total' => 12345, 'balance_due' => 12345]);
        $payroll = PayrollRun::create(['company_id' => $two->id, 'period_year' => 2026, 'period_month' => 12, 'status' => 'draft']);
        $this->actingAs($admin)->get(route('reports.index'))->assertOk()->assertDontSee('INV-PRIVATE-002')->assertDontSee('12,345.000');
        $this->actingAs($admin)->get(route('payroll.show', $payroll))->assertNotFound();
        $this->actingAs($admin)->get(route('payroll.payslips.print', $payroll))->assertNotFound();
        $this->actingAs($admin)->get(route('payroll.export', $payroll))->assertNotFound();
        $this->actingAs($admin)->post(route('payroll.approve', $payroll))->assertNotFound();
        $this->assertSame('draft', $payroll->fresh()->status);
    }

    public function test_other_company_records_are_not_accessible_through_admin_screens(): void
    {
        $one = Company::create(['name' => 'Company One']);
        $two = Company::create(['name' => 'Company Two']);
        $user = User::factory()->create(['company_id' => $one->id, 'role' => 'admin']);
        $customer = Customer::create(['company_id' => $two->id, 'name' => 'Foreign customer']);
        $product = Product::create(['company_id' => $two->id, 'name' => 'Foreign product', 'type' => 'product', 'unit' => 'pc']);
        $supplier = Supplier::create(['company_id' => $two->id, 'name' => 'Foreign supplier']);
        $project = Project::create(['company_id' => $two->id, 'customer_id' => $customer->id, 'name' => 'Foreign project', 'project_number' => 'PRJ-FOREIGN']);
        $employee = Employee::create(['company_id' => $two->id, 'employee_number' => 'EMP-FOREIGN', 'full_name' => 'Foreign employee']);
        $vehicle = Vehicle::create(['company_id' => $two->id, 'vehicle_number' => 'VEH-FOREIGN', 'registration_plate' => 'FOREIGN']);
        foreach ([['customers.edit', $customer], ['products.edit', $product], ['suppliers.edit', $supplier], ['projects.show', $project], ['employees.edit', $employee], ['payroll.compensation', $employee], ['vehicles.edit', $vehicle]] as [$route, $record]) {
            $this->actingAs($user)->get(route($route, $record))->assertNotFound();
        }
        foreach ([['customers.index', 'Foreign customer'], ['products.index', 'Foreign product'], ['suppliers.index', 'Foreign supplier'], ['projects.index', 'Foreign project'], ['employees.index', 'Foreign employee'], ['vehicles.index', 'VEH-FOREIGN']] as [$route, $secret]) {
            $this->actingAs($user)->get(route($route))->assertOk()->assertDontSee($secret);
        }
        $this->actingAs($user)->post(route('inventory.movements.store'), ['product_id' => $product->id, 'type' => 'adjustment', 'quantity' => 1, 'movement_date' => now()->toDateString()])->assertNotFound();
    }

    public function test_sales_documents_and_related_actions_are_scoped_to_user_company(): void
    {
        $one = Company::create(['name' => 'Company One']);
        $two = Company::create(['name' => 'Company Two']);
        $user = User::factory()->create(['company_id' => $one->id, 'role' => 'sales']);
        $customer = Customer::create(['company_id' => $two->id, 'name' => 'Secret Customer']);
        $lead = SalesLead::create(['company_id' => $two->id, 'company_name' => 'Secret Lead', 'enquiry' => 'Private enquiry']);
        $quote = Quotation::create(['company_id' => $two->id, 'customer_id' => $customer->id, 'quotation_number' => 'QT-FOREIGN', 'quotation_date' => now(), 'status' => 'accepted']);
        $note = DeliveryNote::create(['company_id' => $two->id, 'quotation_id' => $quote->id, 'number' => 'DN-FOREIGN', 'delivery_date' => now(), 'address' => 'Private', 'recipient' => 'Recipient', 'items' => []]);
        $invoice = Invoice::create(['company_id' => $two->id, 'customer_id' => $customer->id, 'quotation_id' => $quote->id, 'invoice_number' => 'INV-FOREIGN', 'invoice_date' => now(), 'status' => 'issued', 'total' => 25, 'balance_due' => 25]);
        $this->actingAs($user)->get(route('leads.index'))->assertOk()->assertDontSee('Secret Lead');
        $this->actingAs($user)->get(route('quotations.index'))->assertOk()->assertDontSee('QT-FOREIGN');
        $this->actingAs($user)->get(route('delivery-notes.index'))->assertOk()->assertDontSee('DN-FOREIGN');
        $this->actingAs($user)->get(route('invoices.index'))->assertOk()->assertDontSee('INV-FOREIGN');
        $this->actingAs($user)->get(route('leads.show', $lead))->assertNotFound();
        $this->actingAs($user)->get(route('leads.quotation.prepare', $lead))->assertNotFound();
        $this->actingAs($user)->get(route('quotations.show', $quote))->assertNotFound();
        $this->actingAs($user)->post(route('quotations.transition', $quote), ['action' => 'sent'])->assertNotFound();
        $this->actingAs($user)->get(route('delivery-notes.show', $note))->assertNotFound();
        $this->actingAs($user)->get(route('delivery-notes.create', $quote))->assertNotFound();
        $this->actingAs($user)->get(route('quotations.invoice.review', $quote))->assertNotFound();
        $this->actingAs($user)->post(route('quotations.invoice', $quote))->assertNotFound();
        $this->actingAs($user)->get(route('invoices.show', $invoice))->assertNotFound();
        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertDontSee('Secret Lead')->assertDontSee('QT-FOREIGN')->assertDontSee('INV-FOREIGN');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\SalesLead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesLeadTest extends TestCase
{
    use RefreshDatabase;

    public function test_lead_creation_and_company_boundaries(): void
    {
        $company = Company::create(['name' => 'First']);
        $other = Company::create(['name' => 'Second']);
        $user = User::factory()->create(['company_id' => $company->id, 'role' => 'sales']);
        $customer = Customer::create(['company_id' => $company->id, 'name' => 'Local customer']);
        $foreign = Customer::create(['company_id' => $other->id, 'name' => 'Other customer']);
        $this->actingAs($user)->post(route('leads.store'), ['company_name' => 'Local', 'enquiry' => 'Equipment', 'customer_id' => $customer->id])->assertRedirect();
        $lead = SalesLead::firstOrFail();
        $this->assertSame($company->id, $lead->company_id);
        $this->actingAs($user)->get(route('leads.show', $lead))->assertOk();
        $this->actingAs($user)->post(route('leads.store'), ['company_name' => 'Other', 'enquiry' => 'Equipment', 'customer_id' => $foreign->id])->assertSessionHasErrors('customer_id');
        $otherLead = SalesLead::create(['company_id' => $other->id, 'company_name' => 'Other', 'enquiry' => 'Enquiry']);
        $this->actingAs($user)->get(route('leads.show', $otherLead))->assertNotFound();
    }

    public function test_staff_can_link_a_customer_and_prefill_a_quotation(): void
    {
        $company = Company::create(['name' => 'First']);
        $user = User::factory()->create(['company_id' => $company->id, 'role' => 'sales']);
        $customer = Customer::create(['company_id' => $company->id, 'name' => 'Acme']);
        $lead = SalesLead::create(['company_id' => $company->id, 'company_name' => 'Acme', 'enquiry' => 'Need cables', 'contact_name' => 'Sam']);
        $this->actingAs($user)->get(route('leads.quotation.prepare', $lead))->assertOk()->assertSee('Possible existing customers');
        $this->actingAs($user)->post(route('leads.quotation.customer', $lead), ['choice' => 'existing', 'customer_id' => $customer->id])->assertRedirect(route('quotations.create', ['lead' => $lead->id]));
        $this->actingAs($user)->get(route('quotations.create', ['lead' => $lead->id]))->assertOk()->assertSee('Need cables')->assertSee('Contact: Sam');
    }
    public function test_new_customer_is_created_only_with_a_valid_quotation(): void
    {
        $company = Company::create(['name' => 'First']);
        $user = User::factory()->create(['company_id' => $company->id, 'role' => 'sales']);
        $lead = SalesLead::create(['company_id' => $company->id, 'company_name' => 'New client', 'enquiry' => 'Cables']);
        $this->actingAs($user)->post(route('leads.quotation.customer', $lead), ['choice' => 'new', 'confirm_new' => 1])->assertRedirect();
        $this->assertDatabaseCount('customers', 0);
        $this->actingAs($user)->get(route('quotations.create', ['lead' => $lead->id, 'new_customer' => 1]))->assertOk()->assertSee('created when quotation is saved');
        $payload = ['sales_lead_id' => $lead->id, 'create_lead_customer' => 1, 'quotation_date' => '2026-12-22', 'status' => 'draft', 'items' => [['description' => 'Cable', 'quantity' => 1, 'unit' => 'pcs', 'unit_price' => 10, 'product_id' => null]]];
        $invalid = $payload; $invalid['items'][0]['quantity'] = 0;
        $this->actingAs($user)->post(route('quotations.store'), $invalid)->assertSessionHasErrors();
        $this->assertDatabaseCount('customers', 0);
        $this->assertNull($lead->fresh()->customer_id);
        $this->actingAs($user)->post(route('quotations.store'), $payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('customers', 1);
        $this->assertNotNull($lead->fresh()->customer_id);
        $this->assertDatabaseHas('quotations', ['sales_lead_id' => $lead->id, 'customer_id' => $lead->fresh()->customer_id]);
    }

    public function test_customer_information_is_company_isolated(): void
    {
        $company = Company::create(['name' => 'First']);
        $other = Company::create(['name' => 'Second']);
        $user = User::factory()->create(['company_id' => $company->id, 'role' => 'sales']);
        $foreign = Customer::create(['company_id' => $other->id, 'name' => 'Other']);
        $this->actingAs($user)->get(route('customers.show', $foreign))->assertNotFound();
    }

}

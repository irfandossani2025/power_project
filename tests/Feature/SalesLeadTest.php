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
}

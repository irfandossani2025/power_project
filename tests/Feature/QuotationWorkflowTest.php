<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuotationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_quotation_transitions_are_explicit_and_accepted_quote_is_locked(): void
    {
        $company = Company::create(['name' => 'Business']);
        $customer = Customer::create(['company_id' => $company->id, 'name' => 'Customer']);
        $quote = Quotation::create(['company_id' => $company->id, 'customer_id' => $customer->id, 'quotation_number' => 'QT-TEST', 'quotation_date' => now(), 'status' => 'draft']);
        $user = User::factory()->create(['company_id' => $company->id]);
        $this->actingAs($user)->post(route('quotations.transition', $quote), ['action' => 'accepted'])->assertStatus(422);
        $this->actingAs($user)->post(route('quotations.transition', $quote), ['action' => 'sent'])->assertRedirect();
        $this->actingAs($user)->post(route('quotations.transition', $quote), ['action' => 'accepted'])->assertRedirect();
        $this->assertSame('accepted', $quote->fresh()->status);
        $this->actingAs($user)->from(route('quotations.show', $quote))->get(route('quotations.edit', $quote))->assertRedirect()->assertSessionHasErrors('status');
    }

    public function test_an_authenticated_user_can_open_the_new_quotation_screen(): void
    {
        $response = $this->actingAs(User::factory()->create())->get('/quotations/create');

        $response->assertOk();
        $response->assertSee('New quotation');
    }

    public function test_a_draft_quotation_cannot_be_converted_to_an_invoice(): void
    {
        $company = Company::create(['name' => 'My Business']);
        $customer = Customer::create(['company_id' => $company->id, 'name' => 'Customer']);
        $quotation = Quotation::create(['company_id' => $company->id, 'customer_id' => $customer->id, 'quotation_number' => 'QT-2026-0001', 'quotation_date' => now(), 'status' => 'draft', 'subtotal' => 100, 'total' => 100]);

        $this->actingAs(User::factory()->create())->post(route('quotations.invoice', $quotation))->assertStatus(422);

        $this->assertDatabaseCount('invoices', 0);
        $this->assertSame('draft', $quotation->fresh()->status);
    }

    public function test_quotation_creation_preserves_catalogue_price_discount_and_vat(): void
    {
        $company = Company::create(['name' => 'My Business']);
        $customer = Customer::create(['company_id' => $company->id, 'name' => 'Customer']);
        $product = Product::create(['company_id' => $company->id, 'name' => 'Cable', 'type' => 'product', 'unit' => 'pcs']);

        $this->actingAs(User::factory()->create())->post(route('quotations.store'), [
            'customer_id' => $customer->id, 'quotation_date' => '2026-11-03', 'status' => 'draft',
            'items' => [['product_id' => $product->id, 'description' => 'Cable', 'quantity' => 10, 'unit' => 'pcs', 'unit_price' => 10, 'discount_percentage' => 10, 'vat_rate' => 5]],
        ])->assertRedirect();

        $quote = Quotation::firstOrFail();
        $this->assertSame('draft', $quote->status);
        $this->assertEquals(100, $quote->subtotal);
        $this->assertEquals(10, $quote->discount_total);
        $this->assertEquals(4.5, $quote->vat_total);
        $this->assertEquals(94.5, $quote->total);
        $this->assertEquals(10, $quote->items->first()->unit_price);
        $this->assertEquals(10, $quote->items->first()->discount_percentage);
        $this->assertEquals(5, $quote->items->first()->vat_rate);
    }

    public function test_quotation_rejects_customer_and_item_from_another_business(): void
    {
        $company = Company::create(['name' => 'My Business']);
        $otherCompany = Company::create(['name' => 'Other Business']);
        $foreignCustomer = Customer::create(['company_id' => $otherCompany->id, 'name' => 'Foreign Customer']);
        $foreignProduct = Product::create(['company_id' => $otherCompany->id, 'name' => 'Foreign Item', 'type' => 'product', 'unit' => 'pc']);

        $this->actingAs(User::factory()->create())->from(route('quotations.create'))->post(route('quotations.store'), [
            'customer_id' => $foreignCustomer->id,
            'quotation_date' => '2026-11-03',
            'status' => 'draft',
            'items' => [['product_id' => $foreignProduct->id, 'description' => 'Foreign Item', 'quantity' => 1, 'unit' => 'pc', 'unit_price' => 10]],
        ])->assertRedirect(route('quotations.create'))->assertSessionHasErrors('customer_id');

        $this->assertDatabaseCount('quotations', 0);
    }
}

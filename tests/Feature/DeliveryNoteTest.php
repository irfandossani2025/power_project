<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\DeliveryNote;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeliveryNoteTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_delivery_is_idempotent_and_does_not_post_stock_or_ledger(): void
    {
        $company = Company::create(['name' => 'Business']);
        $customer = Customer::create(['company_id' => $company->id, 'name' => 'Customer']);
        $product = Product::create(['company_id' => $company->id, 'name' => 'Cable', 'type' => 'product', 'unit' => 'pc']);
        $quote = Quotation::create(['company_id' => $company->id, 'customer_id' => $customer->id, 'quotation_number' => 'QT-1', 'quotation_date' => now(), 'status' => 'accepted']);
        $quote->items()->create(['product_id' => $product->id, 'description' => 'Cable', 'quantity' => 3, 'unit' => 'pc', 'unit_price' => 5, 'vat_rate' => 5, 'line_subtotal' => 15, 'line_vat' => .75, 'line_total' => 15.75]);
        $user = User::factory()->create(['company_id' => $company->id, 'role' => 'sales']);
        $data = ['delivery_date' => '2026-12-19', 'address' => 'Muscat', 'recipient' => 'Alex', 'full_delivery' => 1];
        $this->actingAs($user)->post(route('delivery-notes.store', $quote), array_diff_key($data, ['full_delivery' => true]))->assertSessionHasErrors('full_delivery');
        $this->actingAs($user)->post(route('delivery-notes.store', $quote), $data)->assertRedirect();
        $note = DeliveryNote::firstOrFail();
        $this->actingAs($user)->post(route('delivery-notes.store', $quote), $data)->assertRedirect(route('delivery-notes.show', $note));
        $this->assertDatabaseCount('delivery_notes', 1);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('journal_entries', 0);
        $this->actingAs($user)->get(route('delivery-notes.show', $note))->assertOk()->assertSee('Cable')->assertDontSee('UNIT PRICE')->assertDontSee('VAT</th>', false)->assertSee('Review &amp; issue invoice', false);
        $invoice = Invoice::create(['company_id' => $company->id, 'customer_id' => $customer->id, 'quotation_id' => $quote->id, 'invoice_number' => 'INV-1', 'invoice_date' => now(), 'status' => 'issued']);
        $this->actingAs($user)->get(route('delivery-notes.show', $note))->assertOk()->assertSee('View invoice')->assertSee(route('invoices.show', $invoice))->assertDontSee('Review &amp; issue invoice', false);
    }
}

<?php

use Illuminate\Support\Facades\Mail;
use Webkul\Customer\Models\Customer;
use Webkul\Faker\Helpers\Product as ProductFaker;
use Webkul\Sales\Models\Invoice;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Models\OrderAddress;
use Webkul\Sales\Models\OrderComment;
use Webkul\Sales\Models\OrderItem;
use Webkul\Sales\Models\OrderPayment;

use function Pest\Laravel\get;
use function Pest\Laravel\put;

function createCodOrderForEditTest(): array
{
    $productA = (new ProductFaker([
        'attributes' => [5 => 'new'],
        'attribute_value' => ['new' => ['boolean_value' => true]],
    ]))->getSimpleProductFactory()->create(['price' => 7.000]);

    $productB = (new ProductFaker([
        'attributes' => [5 => 'new'],
        'attribute_value' => ['new' => ['boolean_value' => true]],
    ]))->getSimpleProductFactory()->create(['price' => 3.000]);

    $customer = Customer::factory()->create();

    $order = Order::factory()->create([
        'customer_id' => $customer->id,
        'customer_email' => $customer->email,
        'customer_first_name' => $customer->first_name,
        'customer_last_name' => $customer->last_name,
        'status' => 'pending',
        'shipping_amount' => 2.000,
        'base_shipping_amount' => 2.000,
        'shipping_amount_incl_tax' => 2.000,
        'base_shipping_amount_incl_tax' => 2.000,
        'sub_total' => 7.000,
        'base_sub_total' => 7.000,
        'grand_total' => 9.000,
        'base_grand_total' => 9.000,
    ]);

    $orderItem = OrderItem::factory()->create([
        'product_id' => $productA->id,
        'product_type' => get_class($productA),
        'order_id' => $order->id,
        'sku' => $productA->sku,
        'type' => $productA->type,
        'name' => $productA->name,
        'qty_ordered' => 1,
        'qty_invoiced' => 0,
        'price' => 7.000,
        'base_price' => 7.000,
        'total' => 7.000,
        'base_total' => 7.000,
    ]);

    OrderAddress::factory()->create([
        'order_id' => $order->id,
        'customer_id' => $customer->id,
        'address_type' => OrderAddress::ADDRESS_TYPE_BILLING,
        'phone' => '+96599998888',
    ]);

    OrderAddress::factory()->create([
        'order_id' => $order->id,
        'customer_id' => $customer->id,
        'address_type' => OrderAddress::ADDRESS_TYPE_SHIPPING,
        'phone' => '+96599998888',
    ]);

    OrderPayment::factory()->create([
        'order_id' => $order->id,
        'method' => 'cashondelivery',
        'method_title' => 'Cash On Delivery',
    ]);

    return [$order, $orderItem, $productA, $productB];
}

it('shows the order edit page for an un-invoiced COD order', function () {
    $this->loginAsAdmin();

    [$order] = createCodOrderForEditTest();

    get(route('admin.sales.orders.edit', $order->id))
        ->assertOk()
        ->assertSeeText($order->increment_id);
});

it('updates an un-invoiced order by adding a product and removing shipping fees', function () {
    $this->loginAsAdmin();

    [$order, $orderItem, $productA, $productB] = createCodOrderForEditTest();

    put(route('admin.sales.orders.update', $order->id), [
        'items' => [
            [
                'order_item_id' => $orderItem->id,
                'product_id' => $productA->id,
                'qty' => 1,
                'price' => 7.000,
                'discount_amount' => 0,
                'tax_amount' => 0,
            ],
            [
                'order_item_id' => null,
                'product_id' => $productB->id,
                'qty' => 1,
                'price' => 3.000,
                'discount_amount' => 0,
                'tax_amount' => 0,
            ],
        ],
        'shipping_amount' => 0,
        'phone' => '55554444',
        'note' => 'Added 3 KD item for free shipping via WhatsApp',
        'sync_daftra' => 0,
        'create_invoice' => 0,
    ])->assertRedirect(route('admin.sales.orders.view', $order->id));

    $order->refresh();

    expect($order->items)->toHaveCount(2);
    expect((float) $order->base_shipping_amount)->toBe(0.0);
    expect((float) $order->base_sub_total)->toBe(10.0);
    expect((float) $order->base_grand_total)->toBe(10.0);
    expect($order->invoices)->toHaveCount(0);
    expect(OrderComment::where('order_id', $order->id)->exists())->toBeTrue();
});

it('updates an un-invoiced order and creates the invoice in one step when requested', function () {
    Mail::fake();

    $this->loginAsAdmin();

    [$order, $orderItem, $productA, $productB] = createCodOrderForEditTest();

    $response = put(route('admin.sales.orders.update', $order->id), [
        'items' => [
            [
                'order_item_id' => $orderItem->id,
                'product_id' => $productA->id,
                'qty' => 1,
                'price' => 7.000,
                'discount_amount' => 0,
                'tax_amount' => 0,
            ],
            [
                'order_item_id' => null,
                'product_id' => $productB->id,
                'qty' => 1,
                'price' => 3.000,
                'discount_amount' => 0,
                'tax_amount' => 0,
            ],
        ],
        'shipping_amount' => 0,
        'phone' => '55554444',
        'note' => 'Customer agreed to add item and get free delivery',
        'sync_daftra' => 0,
        'create_invoice' => 1,
    ]);

    $order->refresh();
    $invoice = Invoice::where('order_id', $order->id)->first();

    expect($invoice)->not->toBeNull();
    $response->assertRedirect(route('admin.sales.invoices.view', $invoice->id));

    expect($invoice->items)->toHaveCount(2);
    expect((float) $invoice->base_shipping_amount)->toBe(0.0);
    expect((float) $invoice->base_grand_total)->toBe(10.0);
    expect((float) $order->base_grand_total)->toBe(10.0);
    expect((float) $order->base_grand_total_invoiced)->toBe(10.0);
});

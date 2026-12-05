<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Contact;
use App\Models\DeliveryOrder;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Journal;
use App\Models\PosShift;
use App\Models\SalesInvoice;
use App\Models\SalesOrder;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesTitipanWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Contact $customer;

    protected Warehouse $warehouse;

    protected Unit $kgUnit;

    protected ItemCategory $category;

    protected ChartOfAccount $cashAcc;

    protected ChartOfAccount $invAcc;

    protected ChartOfAccount $cogsAcc;

    protected ChartOfAccount $salesAcc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::where('email', 'admin@erp.local')->firstOrFail();
        $this->customer = Contact::where('type', 'customer')->firstOrFail();
        $this->warehouse = Warehouse::where('is_active', true)->firstOrFail();
        $this->kgUnit = Unit::firstOrCreate(['symbol' => 'Kg'], ['name' => 'Kilogram']);
        $this->cashAcc = ChartOfAccount::where('code', '1001')->firstOrFail();
        $this->invAcc = ChartOfAccount::where('code', '1201')->firstOrFail();
        $this->cogsAcc = ChartOfAccount::where('code', '5001')->firstOrFail();
        $this->salesAcc = ChartOfAccount::where('code', '4001')->firstOrFail();

        $this->category = ItemCategory::create([
            'code' => 'CAT-TITIPAN',
            'name' => 'Produk Daging Titipan',
            'type' => 'finished_good',
            'inventory_account_id' => $this->invAcc->id,
            'cogs_account_id' => $this->cogsAcc->id,
            'sales_account_id' => $this->salesAcc->id,
        ]);
    }

    public function test_so_do_and_invoice_preserve_titipan_surcharge_on_kg_without_koli_multiplier(): void
    {
        $item = Item::create([
            'code' => 'DGG-TIT-01',
            'name' => 'Daging Chuck Roll',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 80000,
            'selling_price' => 100000,
            'current_stock' => 0,
            'current_koli' => 0,
            'is_active' => true,
        ]);

        app(InventoryService::class)->recordStockMovement(
            $item->id,
            $this->warehouse->id,
            'OPENING',
            1,
            'OPN-TIT-01',
            'in',
            100.00,
            80000,
            'Stok awal test titipan',
            date('Y-m-d'),
            10.00
        );

        // SO: 25.5 kg (koli 3, koli does NOT multiply price) @ 100.000 + titipan 2.000/kg
        // lineTotal = 25.5 * (100.000 + 2.000) = 2.601.000
        $soRes = $this->actingAs($this->admin)->post(route('sales.so.store'), [
            'customer_id' => $this->customer->id,
            'order_date' => date('Y-m-d'),
            'items' => [
                [
                    'item_id' => $item->id,
                    'koli' => 3,
                    'quantity' => 25.5,
                    'unit_price' => 100000,
                    'titipan' => 2000,
                ],
            ],
        ]);
        $soRes->assertRedirect(route('sales.so.index'));

        $so = SalesOrder::with('items')->latest('id')->firstOrFail();
        $this->assertEquals(2601000.00, (float) $so->grand_total);
        $this->assertEquals(51000.00, (float) $so->total_titipan);
        $this->assertEquals(2000.00, (float) $so->items->first()->titipan);

        // Create DO from SO -> carries titipan onto DO item
        $doRes = $this->actingAs($this->admin)->post(route('sales.do.store'), [
            'sales_order_id' => $so->id,
            'warehouse_id' => $this->warehouse->id,
            'delivery_date' => date('Y-m-d'),
            'items' => [
                [
                    'item_id' => $item->id,
                    'koli' => 3,
                    'quantity' => 25.5,
                ],
            ],
        ]);
        $doRes->assertRedirect(route('sales.do.index'));

        $do = DeliveryOrder::with('items')->latest('id')->firstOrFail();
        $this->assertEquals(2000.00, (float) $do->items->first()->titipan);

        // Create Sales Invoice from DO -> titipan flows through and journal is balanced
        $invRes = $this->actingAs($this->admin)->post(route('sales.invoices.store'), [
            'delivery_order_id' => $do->id,
            'customer_id' => $this->customer->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+14 days')),
            'tax_rate' => 0,
            'items' => [
                [
                    'item_id' => $item->id,
                    'koli' => 3,
                    'quantity' => 25.5,
                    'unit_price' => 100000,
                    'titipan' => 2000,
                ],
            ],
        ]);
        $invRes->assertRedirect(route('sales.invoices.index'));

        $invoice = SalesInvoice::with(['items', 'journal'])->latest('id')->firstOrFail();
        $this->assertEquals(2601000.00, (float) $invoice->subtotal);
        $this->assertEquals(51000.00, (float) $invoice->total_titipan);
        $this->assertEquals(2601000.00, (float) $invoice->grand_total);
        $this->assertTrue((bool) $invoice->journal->is_balanced);
        $this->assertEquals(2601000.00, (float) $invoice->journal->total_debit);

        $printRes = $this->actingAs($this->admin)->get(route('sales.invoices.print', $invoice->id));
        $printRes->assertStatus(200);
        $printRes->assertSee('102.000');
        $printRes->assertSee('2.601.000');
        $printRes->assertDontSee('Titipan');
    }

    public function test_direct_sales_invoice_create_and_edit_with_titipan_updates_journal(): void
    {
        $item = Item::create([
            'code' => 'DGG-TIT-02',
            'name' => 'Iga Sapi Super',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 70000,
            'selling_price' => 95000,
            'allow_change_price' => false,
            'current_stock' => 0,
            'current_koli' => 0,
            'is_active' => true,
        ]);

        app(InventoryService::class)->recordStockMovement(
            $item->id,
            $this->warehouse->id,
            'OPENING',
            2,
            'OPN-TIT-02',
            'in',
            50.00,
            70000,
            'Stok awal iga',
            date('Y-m-d'),
            5.00
        );

        // Direct invoice: 10 kg (koli 2) @ 95.000 + titipan 1.500 = 965.000
        $storeRes = $this->actingAs($this->admin)->post(route('sales.invoices.store'), [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+7 days')),
            'tax_rate' => 0,
            'items' => [
                [
                    'item_id' => $item->id,
                    'koli' => 2,
                    'quantity' => 10,
                    'unit_price' => 95000,
                    'titipan' => 1500,
                ],
            ],
        ]);
        $storeRes->assertRedirect(route('sales.invoices.index'));

        $invoice = SalesInvoice::with('journal')->latest('id')->firstOrFail();
        $this->assertEquals(965000.00, (float) $invoice->grand_total);
        $this->assertEquals(15000.00, (float) $invoice->total_titipan);

        // Edit titipan from 1.500 -> 3.000 -> total becomes 10 * (95.000 + 3.000) = 980.000
        $editRes = $this->actingAs($this->admin)->put(route('sales.invoices.update', $invoice->id), [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+7 days')),
            'tax_rate' => 0,
            'items' => [
                [
                    'item_id' => $item->id,
                    'koli' => 2,
                    'quantity' => 10,
                    'unit_price' => 95000,
                    'titipan' => 3000,
                ],
            ],
        ]);
        $editRes->assertRedirect(route('sales.invoices.show', $invoice->id));

        $invoice->refresh();
        $this->assertEquals(980000.00, (float) $invoice->grand_total);
        $this->assertEquals(30000.00, (float) $invoice->total_titipan);

        $journal = Journal::findOrFail($invoice->journal_id);
        $this->assertTrue((bool) $journal->is_balanced);
        // 980.000 AR/Rev + 700.000 COGS/Inv = 1.680.000
        $this->assertEquals(1680000.00, (float) $journal->total_debit);
    }

    public function test_pos_checkout_with_titipan_and_negative_titipan_or_below_margin_validation(): void
    {
        $item = Item::create([
            'code' => 'DGG-POS-TIT',
            'name' => 'Sandung Lamur POS',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 50000,
            'selling_price' => 60000,
            'min_margin_percent' => 10, // min base price = 55.000
            'current_stock' => 0,
            'current_koli' => 0,
            'is_active' => true,
        ]);

        app(InventoryService::class)->recordStockMovement(
            $item->id,
            $this->warehouse->id,
            'OPENING',
            3,
            'OPN-POS-TIT',
            'in',
            40.00,
            50000,
            'Stok POS',
            date('Y-m-d'),
            4.00
        );

        $branch = Branch::firstOrCreate(
            ['code' => 'HO'],
            ['name' => 'Kantor Pusat', 'cash_account_id' => $this->cashAcc->id, 'is_main' => true, 'is_active' => true]
        );
        PosShift::create([
            'branch_id' => $branch->id,
            'user_id' => $this->admin->id,
            'cash_account_id' => $this->cashAcc->id,
            'shift_number' => 'SHIFT-TIT-01',
            'start_time' => now(),
            'starting_cash' => 100000,
            'closing_cash_expected' => 100000,
            'status' => 'open',
        ]);

        // 1. Negative titipan must fail with 422
        $negRes = $this->actingAs($this->admin)->postJson(route('pos.store'), [
            'warehouse_id' => $this->warehouse->id,
            'customer_id' => $this->customer->id,
            'payment_method' => 'cash',
            'account_id' => $this->cashAcc->id,
            'paid_amount' => 300000,
            'items' => [
                [
                    'item_id' => $item->id,
                    'koli' => 1,
                    'quantity' => 5,
                    'unit_price' => 60000,
                    'titipan' => -500,
                ],
            ],
        ]);
        $negRes->assertStatus(422);

        // 2. Base unit_price (52.000) below 55.000 minimum MUST fail even if titipan makes unit_price+titipan >= 55.000
        $marginRes = $this->actingAs($this->admin)->postJson(route('pos.store'), [
            'warehouse_id' => $this->warehouse->id,
            'customer_id' => $this->customer->id,
            'payment_method' => 'cash',
            'account_id' => $this->cashAcc->id,
            'paid_amount' => 300000,
            'items' => [
                [
                    'item_id' => $item->id,
                    'koli' => 1,
                    'quantity' => 5,
                    'unit_price' => 52000,
                    'titipan' => 5000,
                ],
            ],
        ]);
        $marginRes->assertStatus(422);

        // 3. Valid POS checkout with titipan: 5 kg @ 60.000 + 2.500 titipan = 312.500
        $okRes = $this->actingAs($this->admin)->postJson(route('pos.store'), [
            'warehouse_id' => $this->warehouse->id,
            'customer_id' => $this->customer->id,
            'payment_method' => 'cash',
            'account_id' => $this->cashAcc->id,
            'paid_amount' => 350000,
            'items' => [
                [
                    'item_id' => $item->id,
                    'koli' => 1,
                    'quantity' => 5,
                    'unit_price' => 60000,
                    'titipan' => 2500,
                ],
            ],
        ]);
        $okRes->assertStatus(200)->assertJson(['success' => true]);

        $posInvoice = SalesInvoice::with('items')->latest('id')->firstOrFail();
        $this->assertEquals(312500.00, (float) $posInvoice->grand_total);
        $this->assertEquals(12500.00, (float) $posInvoice->total_titipan);

        $receiptRes = $this->actingAs($this->admin)->get(route('pos.receipt', $posInvoice->id));
        $receiptRes->assertStatus(200)
            ->assertSee('62.500')
            ->assertSee('312.500')
            ->assertDontSee('Titipan');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Contact;
use App\Models\DeliveryOrder;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\PosShift;
use App\Models\SalesInvoice;
use App\Models\SalesOrder;
use App\Models\StockLedger;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesMultiUomKoliKgWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Contact $customer;

    protected Warehouse $warehouse;

    protected Unit $kgUnit;

    protected ItemCategory $category;

    protected ChartOfAccount $cashAcc;

    protected ChartOfAccount $arAcc;

    protected ChartOfAccount $invAcc;

    protected ChartOfAccount $revenueAcc;

    protected ChartOfAccount $cogsAcc;

    protected ChartOfAccount $taxAcc;

    protected Item $meatItem;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::where('email', 'admin@erp.local')->firstOrFail();
        $this->customer = Contact::where('type', 'customer')->firstOrFail();
        $this->warehouse = Warehouse::where('is_active', true)->firstOrFail();
        $this->kgUnit = Unit::firstOrCreate(['symbol' => 'Kg'], ['name' => 'Kilogram']);

        $this->cashAcc = ChartOfAccount::where('code', '1001')->firstOrFail();
        $this->arAcc = ChartOfAccount::where('code', '1101')->firstOrFail();
        $this->invAcc = ChartOfAccount::where('code', '1201')->firstOrFail();
        $this->revenueAcc = ChartOfAccount::where('code', '4001')->firstOrFail();
        $this->cogsAcc = ChartOfAccount::where('code', '5001')->firstOrFail();
        $this->taxAcc = ChartOfAccount::where('code', '2003')->firstOrFail();

        $this->category = ItemCategory::create([
            'code' => 'CAT-R2-MEAT',
            'name' => 'Daging Segar R2',
            'type' => 'finished_good',
            'min_margin_percent' => 0,
            'inventory_account_id' => $this->invAcc->id,
            'cogs_account_id' => $this->cogsAcc->id,
            'sales_account_id' => $this->revenueAcc->id,
        ]);

        $this->meatItem = Item::create([
            'code' => 'R2-BEEF-01',
            'name' => 'Daging Tenderloin Kg',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 90000,
            'selling_price' => 135000,
            'current_stock' => 0,
            'current_koli' => 0,
            'min_stock' => 5,
            'is_active' => true,
        ]);

        // Seed initial stock: 100.00 Kg and 10.00 Koli in the active warehouse
        app(InventoryService::class)->recordStockMovement(
            $this->meatItem->id,
            $this->warehouse->id,
            'OPENING_BALANCE',
            null,
            'INIT-R2-001',
            'in',
            100.00,
            90000,
            'Stok awal R2',
            date('Y-m-d'),
            10.00
        );
        $this->meatItem->refresh();
    }

    private function openPosShift(): PosShift
    {
        $branch = Branch::firstOrCreate(
            ['code' => 'HO'],
            ['name' => 'Kantor Pusat', 'cash_account_id' => $this->cashAcc->id, 'is_main' => true, 'is_active' => true]
        );

        return PosShift::create([
            'branch_id' => $branch->id,
            'user_id' => $this->admin->id,
            'cash_account_id' => $this->cashAcc->id,
            'shift_number' => 'SHIFT-R2-'.uniqid(),
            'start_time' => now(),
            'starting_cash' => 100000,
            'closing_cash_expected' => 100000,
            'status' => 'open',
        ]);
    }

    public function test_direct_sales_invoice_with_independent_koli_and_kg_updates_stock_prices_by_kg_only_and_renders_html(): void
    {
        // 1. Direct Sales Invoice with 2.5 Koli and 42.50 Kg @ 135.000/Kg + 11% tax
        $resp1 = $this->actingAs($this->admin)->post(route('sales.invoices.store'), [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+14 days')),
            'tax_rate' => 11,
            'items' => [
                [
                    'item_id' => $this->meatItem->id,
                    'koli' => 2.5,
                    'quantity' => 42.50,
                    'unit_price' => 135000,
                ],
            ],
        ]);
        $resp1->assertRedirect(route('sales.invoices.index'));

        $invoice1 = SalesInvoice::latest('id')->firstOrFail();
        // Subtotal strictly = 42.50 * 135.000 = 5.737.500 (never multiplied by koli 2.5)
        $this->assertEquals(5737500.00, (float) $invoice1->subtotal);
        $this->assertEquals(631125.00, (float) $invoice1->tax_amount);
        $this->assertEquals(6368625.00, (float) $invoice1->grand_total);

        $line1 = $invoice1->items()->firstOrFail();
        $this->assertEquals(42.50, (float) $line1->quantity);
        $this->assertEquals('2.5', $line1->koli);
        $this->assertEquals(5737500.00, (float) $line1->subtotal);

        $this->meatItem->refresh();
        $this->assertEquals(57.50, (float) $this->meatItem->current_stock);
        $this->assertEquals(7.50, (float) $this->meatItem->current_koli);

        $ledger1 = StockLedger::where('reference_type', 'DIRECT_SALES_INVOICE')
            ->where('reference_id', $invoice1->id)
            ->firstOrFail();
        $this->assertEquals(42.50, (float) $ledger1->quantity);
        $this->assertEquals(2.50, (float) $ledger1->koli);
        $this->assertEquals(57.50, (float) $ledger1->current_stock_after);
        $this->assertEquals(7.50, (float) $ledger1->current_koli_after);

        // Verify AR journal entries match kg-only subtotal & grand_total
        $this->assertNotNull($invoice1->journal_id);
        $this->assertDatabaseHas('journal_entries', [
            'journal_id' => $invoice1->journal_id,
            'account_id' => $this->arAcc->id,
            'type' => 'debit',
            'amount' => 6368625,
        ]);
        $this->assertDatabaseHas('journal_entries', [
            'journal_id' => $invoice1->journal_id,
            'account_id' => $this->revenueAcc->id,
            'type' => 'credit',
            'amount' => 5737500,
        ]);
        $this->assertDatabaseHas('journal_entries', [
            'journal_id' => $invoice1->journal_id,
            'account_id' => $this->taxAcc->id,
            'type' => 'credit',
            'amount' => 631125,
        ]);

        // 2. Loose-weight sale: 0 Koli and 5.25 Kg @ 135.000/Kg
        $resp2 = $this->actingAs($this->admin)->post(route('sales.invoices.store'), [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+14 days')),
            'tax_rate' => 0,
            'items' => [
                [
                    'item_id' => $this->meatItem->id,
                    'koli' => 0,
                    'quantity' => 5.25,
                    'unit_price' => 135000,
                ],
            ],
        ]);
        $resp2->assertRedirect(route('sales.invoices.index'));

        $invoice2 = SalesInvoice::latest('id')->firstOrFail();
        $this->assertEquals(708750.00, (float) $invoice2->subtotal);
        $this->assertEquals(708750.00, (float) $invoice2->grand_total);

        $this->meatItem->refresh();
        $this->assertEquals(52.25, (float) $this->meatItem->current_stock);
        $this->assertEquals(7.50, (float) $this->meatItem->current_koli);

        // 3. Verify rendered HTML across Sales Invoice Show/Print and Inventory views
        $showResp = $this->actingAs($this->admin)->get(route('sales.invoices.show', $invoice1->id));
        $showResp->assertStatus(200);
        $showResp->assertSee('42,5 Kg');
        $showResp->assertSee('2.5');
        $showResp->assertSee('5.737.500');
        $showResp->assertSee('6.368.625');

        $printResp = $this->actingAs($this->admin)->get(route('sales.invoices.print', $invoice1->id));
        $printResp->assertStatus(200);
        $printResp->assertSee('42,5');
        $printResp->assertSee('2.5');
        $printResp->assertSee('5.737.500');

        $overviewResp = $this->actingAs($this->admin)->get(route('inventory.overview'));
        $overviewResp->assertStatus(200);
        $overviewResp->assertSee('7,5 Bal/Koli');
        $overviewResp->assertSee('52,25 Kg');

        $movementsResp = $this->actingAs($this->admin)->get(route('inventory.movements'));
        $movementsResp->assertStatus(200);
        $movementsResp->assertSee('-42,50 Kg');
        $movementsResp->assertSee('-2,5 Bal/Koli');

        $stockCardResp = $this->actingAs($this->admin)->get(route('items.stock-card', $this->meatItem->id));
        $stockCardResp->assertStatus(200);
        $stockCardResp->assertSee('52,25');
        $stockCardResp->assertSee('7,5 Bal/Koli');
        $stockCardResp->assertSee('-42,50 Kg');
        $stockCardResp->assertSee('-2,5 Bal/Koli');
    }

    public function test_so_do_sales_invoice_workflow_and_so_duplicate_preserve_koli_and_kg_pricing(): void
    {
        // 1. Create Sales Order with 3 Koli and 30.25 Kg
        $soResp = $this->actingAs($this->admin)->post(route('sales.so.store'), [
            'customer_id' => $this->customer->id,
            'order_date' => date('Y-m-d'),
            'tax_rate' => 0,
            'items' => [
                [
                    'item_id' => $this->meatItem->id,
                    'koli' => '3',
                    'quantity' => 30.25,
                    'unit_price' => 135000,
                ],
            ],
        ]);
        $soResp->assertRedirect(route('sales.so.index'));

        $so = SalesOrder::latest('id')->firstOrFail();
        // 30.25 * 135.000 = 4.083.750
        $this->assertEquals(4083750.00, (float) $so->subtotal);
        $this->assertEquals('3', $so->items->first()->koli);

        // 2. Duplicate SO and verify koli is preserved
        $dupResp = $this->actingAs($this->admin)->post(route('sales.so.duplicate', $so->id));
        $duplicatedSo = SalesOrder::latest('id')->firstOrFail();
        $dupResp->assertRedirect(route('sales.so.show', $duplicatedSo->id));
        $this->assertNotEquals($so->id, $duplicatedSo->id);
        $this->assertEquals('3', $duplicatedSo->items->first()->koli);
        $this->assertEquals(30.25, (float) $duplicatedSo->items->first()->quantity);

        // 3. Create Delivery Order from original SO with 3 Koli and 30.25 Kg
        $doResp = $this->actingAs($this->admin)->post(route('sales.do.store'), [
            'sales_order_id' => $so->id,
            'warehouse_id' => $this->warehouse->id,
            'delivery_date' => date('Y-m-d'),
            'items' => [
                [
                    'item_id' => $this->meatItem->id,
                    'koli' => 3,
                    'quantity' => 30.25,
                ],
            ],
        ]);
        $doResp->assertRedirect(route('sales.do.index'));

        $do = DeliveryOrder::latest('id')->firstOrFail();
        $this->meatItem->refresh();
        $this->assertEquals(69.75, (float) $this->meatItem->current_stock);
        $this->assertEquals(7.00, (float) $this->meatItem->current_koli);

        $doLedger = StockLedger::where('reference_type', 'DELIVERY_ORDER')
            ->where('reference_id', $do->id)
            ->firstOrFail();
        $this->assertEquals(30.25, (float) $doLedger->quantity);
        $this->assertEquals(3.00, (float) $doLedger->koli);
        $this->assertEquals(69.75, (float) $doLedger->current_stock_after);
        $this->assertEquals(7.00, (float) $doLedger->current_koli_after);

        // 4. Create Sales Invoice linked to DO (no double stock deduction)
        $invResp = $this->actingAs($this->admin)->post(route('sales.invoices.store'), [
            'sales_order_id' => $so->id,
            'delivery_order_id' => $do->id,
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+14 days')),
            'tax_rate' => 0,
            'items' => [
                [
                    'item_id' => $this->meatItem->id,
                    'koli' => 3,
                    'quantity' => 30.25,
                    'unit_price' => 135000,
                ],
            ],
        ]);
        $invResp->assertRedirect(route('sales.invoices.index'));

        $invoice = SalesInvoice::latest('id')->firstOrFail();
        $this->assertEquals(4083750.00, (float) $invoice->subtotal);
        $this->assertEquals(4083750.00, (float) $invoice->grand_total);
        $this->assertEquals('3', $invoice->items->first()->koli);

        $this->meatItem->refresh();
        $this->assertEquals(69.75, (float) $this->meatItem->current_stock);
        $this->assertEquals(7.00, (float) $this->meatItem->current_koli);
    }

    public function test_pos_json_checkout_with_decimal_and_zero_koli_updates_stock_and_returns_kg_only_totals(): void
    {
        $this->openPosShift();

        // 1. POS checkout with decimal koli (2.5) and decimal kg (42.50)
        $posResp1 = $this->actingAs($this->admin)->postJson(route('pos.store'), [
            'warehouse_id' => $this->warehouse->id,
            'customer_id' => $this->customer->id,
            'payment_method' => 'cash',
            'account_id' => $this->cashAcc->id,
            'paid_amount' => 6000000,
            'tax_amount' => 0,
            'items' => [
                [
                    'item_id' => $this->meatItem->id,
                    'koli' => 2.5,
                    'quantity' => 42.50,
                    'unit_price' => 135000,
                ],
            ],
        ]);

        $posResp1->assertStatus(200)
            ->assertJson([
                'success' => true,
                'invoice' => [
                    'subtotal' => 5737500,
                    'tax_amount' => 0,
                    'grand_total' => 5737500,
                    'items' => [
                        [
                            'item_id' => $this->meatItem->id,
                            'quantity' => 42.5,
                            'koli' => '2.5',
                            'unit_price' => 135000,
                            'subtotal' => 5737500,
                        ],
                    ],
                ],
            ]);

        $this->meatItem->refresh();
        $this->assertEquals(57.50, (float) $this->meatItem->current_stock);
        $this->assertEquals(7.50, (float) $this->meatItem->current_koli);

        $posInvoiceId = $posResp1->json('invoice_id');
        $this->assertDatabaseHas('stock_ledgers', [
            'item_id' => $this->meatItem->id,
            'warehouse_id' => $this->warehouse->id,
            'reference_type' => 'POS_SALE',
            'reference_id' => $posInvoiceId,
            'quantity' => 42.50,
            'koli' => 2.50,
            'current_stock_after' => 57.50,
            'current_koli_after' => 7.50,
        ]);

        // Verify POS thermal receipt displays both decimal kg & koli and kg-only total
        $receiptResp = $this->actingAs($this->admin)->get(route('pos.receipt', $posInvoiceId));
        $receiptResp->assertStatus(200);
        $receiptResp->assertSee('42,5 Kg');
        $receiptResp->assertSee('(2,5 Koli)');
        $receiptResp->assertSee('5.737.500');

        // 2. POS loose-weight checkout: 0 Koli and 5.25 Kg
        $posResp2 = $this->actingAs($this->admin)->postJson(route('pos.store'), [
            'warehouse_id' => $this->warehouse->id,
            'customer_id' => $this->customer->id,
            'payment_method' => 'cash',
            'account_id' => $this->cashAcc->id,
            'paid_amount' => 800000,
            'tax_amount' => 0,
            'items' => [
                [
                    'item_id' => $this->meatItem->id,
                    'koli' => 0,
                    'quantity' => 5.25,
                    'unit_price' => 135000,
                ],
            ],
        ]);

        $posResp2->assertStatus(200)
            ->assertJson([
                'success' => true,
                'invoice' => [
                    'subtotal' => 708750,
                    'grand_total' => 708750,
                    'items' => [
                        [
                            'item_id' => $this->meatItem->id,
                            'quantity' => 5.25,
                            'koli' => null,
                            'subtotal' => 708750,
                        ],
                    ],
                ],
            ]);

        $this->meatItem->refresh();
        $this->assertEquals(52.25, (float) $this->meatItem->current_stock);
        $this->assertEquals(7.50, (float) $this->meatItem->current_koli);
    }

    public function test_direct_sales_invoice_edit_and_delete_reconcile_stock_koli_and_cogs_journal(): void
    {
        // Create initial Direct Sales Invoice: 2 Koli, 20.00 Kg
        $this->actingAs($this->admin)->post(route('sales.invoices.store'), [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+14 days')),
            'tax_rate' => 0,
            'items' => [
                [
                    'item_id' => $this->meatItem->id,
                    'koli' => '2',
                    'quantity' => 20.00,
                    'unit_price' => 135000,
                ],
            ],
        ])->assertRedirect(route('sales.invoices.index'));

        $invoice = SalesInvoice::latest('id')->firstOrFail();

        // First edit: 3.5 Koli, 35.50 Kg -> subtotal 4.792.500, COGS = 35.50 * 90.000 = 3.195.000
        $this->actingAs($this->admin)->put(route('sales.invoices.update', $invoice->id), [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+14 days')),
            'tax_rate' => 0,
            'items' => [
                [
                    'item_id' => $this->meatItem->id,
                    'koli' => '3.5',
                    'quantity' => 35.50,
                    'unit_price' => 135000,
                ],
            ],
        ])->assertRedirect(route('sales.invoices.show', $invoice->id));

        $invoice->refresh();
        $this->meatItem->refresh();
        $this->assertEquals(64.50, (float) $this->meatItem->current_stock);
        $this->assertEquals(6.50, (float) $this->meatItem->current_koli);
        $this->assertEquals(4792500.00, (float) $invoice->grand_total);
        $this->assertEquals('3.5', $invoice->items->first()->koli);

        // Journal preserves COGS & Inventory entries after edit
        $this->assertTrue((bool) $invoice->journal->is_balanced);
        $this->assertDatabaseHas('journal_entries', [
            'journal_id' => $invoice->journal_id,
            'account_id' => $this->cogsAcc->id,
            'type' => 'debit',
            'amount' => 3195000,
        ]);
        $this->assertDatabaseHas('journal_entries', [
            'journal_id' => $invoice->journal_id,
            'account_id' => $this->invAcc->id,
            'type' => 'credit',
            'amount' => 3195000,
        ]);

        // Second edit: 1.5 Koli, 12.25 Kg (proves repeated edits do not double-reverse stock)
        $this->actingAs($this->admin)->put(route('sales.invoices.update', $invoice->id), [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+14 days')),
            'tax_rate' => 0,
            'items' => [
                [
                    'item_id' => $this->meatItem->id,
                    'koli' => '1.5',
                    'quantity' => 12.25,
                    'unit_price' => 135000,
                ],
            ],
        ])->assertRedirect(route('sales.invoices.show', $invoice->id));

        $this->meatItem->refresh();
        $this->assertEquals(87.75, (float) $this->meatItem->current_stock);
        $this->assertEquals(8.50, (float) $this->meatItem->current_koli);

        // Delete invoice -> stock and koli return cleanly to initial 100.00 Kg & 10.00 Koli
        $this->actingAs($this->admin)->delete(route('sales.invoices.destroy', $invoice->id))
            ->assertRedirect(route('sales.invoices.index'));

        $this->meatItem->refresh();
        $this->assertEquals(100.00, (float) $this->meatItem->current_stock);
        $this->assertEquals(10.00, (float) $this->meatItem->current_koli);
        $this->assertNull(SalesInvoice::find($invoice->id));
    }

    public function test_negative_koli_returns_validation_error_across_sales_and_pos(): void
    {
        $this->openPosShift();

        // Sales Order negative numeric koli -> 302 validation error
        $soResp = $this->actingAs($this->admin)->post(route('sales.so.store'), [
            'customer_id' => $this->customer->id,
            'order_date' => date('Y-m-d'),
            'items' => [
                [
                    'item_id' => $this->meatItem->id,
                    'koli' => -1,
                    'quantity' => 10,
                    'unit_price' => 135000,
                ],
            ],
        ]);
        $soResp->assertSessionHasErrors('items.0.koli');

        // Direct Sales Invoice negative string koli -> 302 validation error
        $invResp = $this->actingAs($this->admin)->post(route('sales.invoices.store'), [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d'),
            'items' => [
                [
                    'item_id' => $this->meatItem->id,
                    'koli' => '-2 Bal',
                    'quantity' => 10,
                    'unit_price' => 135000,
                ],
            ],
        ]);
        $invResp->assertSessionHasErrors('items.0.koli');

        // POS JSON checkout negative koli -> HTTP 422 validation error (never 500)
        $posResp = $this->actingAs($this->admin)->postJson(route('pos.store'), [
            'warehouse_id' => $this->warehouse->id,
            'customer_id' => $this->customer->id,
            'payment_method' => 'cash',
            'account_id' => $this->cashAcc->id,
            'paid_amount' => 1500000,
            'items' => [
                [
                    'item_id' => $this->meatItem->id,
                    'koli' => -0.5,
                    'quantity' => 10,
                    'unit_price' => 135000,
                ],
            ],
        ]);
        $posResp->assertStatus(422)
            ->assertJsonValidationErrors('items.0.koli');
    }
}

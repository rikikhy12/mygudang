<?php

namespace Tests\Feature;

use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Contact;
use App\Models\DeliveryOrder;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Journal;
use App\Models\PosShift;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReturn;
use App\Models\SalesInvoice;
use App\Models\SalesOrder;
use App\Models\StockLedger;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\TestCase;

class AdversarialPurchasingSalesEdgeCaseTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Contact $supplier;

    protected Contact $customer;

    protected Warehouse $warehouse;

    protected Warehouse $secondaryWarehouse;

    protected Unit $kgUnit;

    protected ChartOfAccount $cashAcc;

    protected ChartOfAccount $invAcc;

    protected ChartOfAccount $apAcc;

    protected ChartOfAccount $revAcc;

    protected ChartOfAccount $cogsAcc;

    protected ItemCategory $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::where('email', 'admin@erp.local')->firstOrFail();
        $this->supplier = Contact::where('type', 'supplier')->firstOrFail();
        $this->customer = Contact::where('type', 'customer')->firstOrFail();
        $this->warehouse = Warehouse::where('is_active', true)->firstOrFail();
        $this->secondaryWarehouse = Warehouse::create([
            'code' => 'WH-EDGE-2',
            'name' => 'Gudang Edge Case',
            'is_active' => true,
        ]);
        $this->kgUnit = Unit::firstOrCreate(['symbol' => 'Kg'], ['name' => 'Kilogram']);

        $this->cashAcc = ChartOfAccount::where('code', '1001')->firstOrFail();
        $this->invAcc = ChartOfAccount::where('code', '1201')->firstOrFail();
        $this->apAcc = ChartOfAccount::where('code', '2001')->firstOrFail();
        $this->revAcc = ChartOfAccount::where('code', '4001')->firstOrFail();
        $this->cogsAcc = ChartOfAccount::where('code', '5001')->firstOrFail();

        $this->category = ItemCategory::create([
            'code' => 'CAT-EDGE',
            'name' => 'Kategori Edge Case',
            'type' => 'finished_good',
            'min_margin_percent' => 0,
            'inventory_account_id' => $this->invAcc->id,
            'cogs_account_id' => $this->cogsAcc->id,
            'sales_account_id' => $this->revAcc->id,
        ]);
    }

    private function assertAllJournalsBalanced(): void
    {
        foreach (Journal::with('entries')->get() as $journal) {
            $debit = round((float) $journal->entries->where('type', 'debit')->sum('amount'), 2);
            $credit = round((float) $journal->entries->where('type', 'credit')->sum('amount'), 2);
            $this->assertEquals($debit, $credit, "Unbalanced journal {$journal->journal_number} ({$journal->reference_type})");
        }
    }

    public function test_direct_grn_unit_cost_zero_and_missing_1301_with_explicit_tax_amount_on_pi_confirm(): void
    {
        // Delete COA 1301 beforehand to prove GRN creates/resolves 1301 and never falls back to 2001
        ChartOfAccount::where('code', '1301')->delete();

        $freeItem = Item::create([
            'code' => 'EDGE-FREE-01',
            'name' => 'Sample Daging Gratis',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 50000,
            'selling_price' => 80000,
            'current_stock' => 0,
            'current_koli' => 0,
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)->post(route('procurement.grn.store'), [
            'purchase_order_id' => null,
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'receipt_date' => date('Y-m-d'),
            'items' => [
                [
                    'item_id' => $freeItem->id,
                    'koli' => '2 Bal',
                    'quantity' => 10,
                    'unit_cost' => 0,
                ],
            ],
        ])->assertRedirect(route('procurement.grn.index'));

        $grnFree = GoodsReceipt::latest('id')->firstOrFail();
        $this->assertEquals(0.0, (float) $grnFree->items()->firstOrFail()->unit_cost);
        $this->assertEquals(10.0, (float) $freeItem->fresh()->current_stock);
        $this->assertEquals(2.0, (float) $freeItem->fresh()->current_koli);
        $this->assertEquals(0.0, $this->apAcc->calculateBalance());

        // Direct GRN with unit_cost > 0 followed by Purchase Invoice with explicit tax_amount > 0
        $taxedItem = Item::create([
            'code' => 'EDGE-TAX-01',
            'name' => 'Daging PPN Eksplisit',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 0,
            'selling_price' => 150000,
            'current_stock' => 0,
            'current_koli' => 0,
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)->post(route('procurement.grn.store'), [
            'purchase_order_id' => null,
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'receipt_date' => date('Y-m-d'),
            'items' => [
                [
                    'item_id' => $taxedItem->id,
                    'koli' => '3 Bal',
                    'quantity' => 10,
                    'unit_cost' => 100000,
                ],
            ],
        ])->assertRedirect(route('procurement.grn.index'));

        $grnTax = GoodsReceipt::latest('id')->firstOrFail();
        $unbilledAcc = ChartOfAccount::where('code', '1301')->firstOrFail();
        $this->assertEquals(-1000000.0, $unbilledAcc->calculateBalance());
        $this->assertEquals(0.0, $this->apAcc->calculateBalance());

        $this->actingAs($this->admin)->post(route('procurement.invoices.store'), [
            'supplier_id' => $this->supplier->id,
            'goods_receipt_id' => $grnTax->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+7 days')),
            'tax_rate' => 0,
            'tax_amount' => 110000,
            'save_action' => 'draft',
            'items' => [
                [
                    'item_id' => $taxedItem->id,
                    'koli' => '3 Bal',
                    'quantity' => 10,
                    'unit_price' => 100000,
                ],
            ],
        ]);

        $pi = PurchaseInvoice::latest('id')->firstOrFail();
        $this->assertEquals('draft', $pi->status);
        $this->assertEquals(-1000000.0, $unbilledAcc->calculateBalance());
        $this->assertEquals(0.0, $this->apAcc->calculateBalance());

        $this->actingAs($this->admin)->post(route('procurement.invoices.confirm', $pi->id))
            ->assertRedirect(route('procurement.invoices.show', $pi->id));

        $this->assertEquals('unpaid', $pi->fresh()->status);
        $this->assertEquals(0.0, $unbilledAcc->calculateBalance());
        $this->assertEquals(1110000.0, $this->apAcc->calculateBalance());
        $this->assertAllJournalsBalanced();
    }

    public function test_purchase_invoice_draft_edit_warehouse_confirm_partial_full_payment_and_guards(): void
    {
        $item = Item::create([
            'code' => 'EDGE-GUARD-01',
            'name' => 'Daging Guard R1',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 50000,
            'selling_price' => 90000,
            'current_stock' => 0,
            'current_koli' => 0,
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)->post(route('procurement.invoices.store'), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+7 days')),
            'save_action' => 'draft',
            'items' => [
                ['item_id' => $item->id, 'koli' => '2', 'quantity' => 10, 'unit_price' => 50000],
            ],
        ]);

        $pi = PurchaseInvoice::latest('id')->firstOrFail();

        // Edit draft changing warehouse, qty, koli, and price
        $this->actingAs($this->admin)->put(route('procurement.invoices.update', $pi->id), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->secondaryWarehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+7 days')),
            'items' => [
                ['item_id' => $item->id, 'koli' => '4.5 Bal', 'quantity' => 25.5, 'unit_price' => 60000],
            ],
        ])->assertRedirect(route('procurement.invoices.show', $pi->id));

        $pi->refresh();
        $this->assertEquals('draft', $pi->status);
        $this->assertEquals($this->secondaryWarehouse->id, $pi->warehouse_id);
        $this->assertEquals(0.0, (float) $item->fresh()->current_stock);
        $this->assertEquals(0.0, $this->apAcc->calculateBalance());

        // Confirm -> stock enters secondaryWarehouse
        $this->actingAs($this->admin)->post(route('procurement.invoices.confirm', $pi->id))
            ->assertRedirect(route('procurement.invoices.show', $pi->id));

        $this->assertEquals(25.5, $item->calculateStock($this->secondaryWarehouse->id));
        $this->assertEquals(4.5, $item->calculateKoliStock($this->secondaryWarehouse->id));
        $this->assertEquals(1530000.0, $this->apAcc->calculateBalance());

        // Edit confirmed switching back to primary warehouse
        $this->actingAs($this->admin)->put(route('procurement.invoices.update', $pi->id), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+7 days')),
            'items' => [
                ['item_id' => $item->id, 'koli' => '3', 'quantity' => 20, 'unit_price' => 50000],
            ],
        ])->assertRedirect(route('procurement.invoices.show', $pi->id));

        $this->assertEquals(0.0, $item->calculateStock($this->secondaryWarehouse->id));
        $this->assertEquals(20.0, $item->calculateStock($this->warehouse->id));
        $this->assertEquals(3.0, $item->calculateKoliStock($this->warehouse->id));
        $this->assertEquals(1000000.0, $this->apAcc->calculateBalance());

        // Partial payment 400,000
        $this->actingAs($this->admin)->post(route('finance.cash-out.store'), [
            'payment_mode' => 'single',
            'account_id' => $this->cashAcc->id,
            'transaction_date' => date('Y-m-d'),
            'contact_id' => $this->supplier->id,
            'purchase_invoice_id' => $pi->id,
            'description' => 'Partial AP',
            'items' => [['account_id' => $this->apAcc->id, 'amount' => 400000]],
        ])->assertRedirect(route('finance.index'));

        $this->assertEquals('partial', $pi->fresh()->status);

        // Attempt reducing grand_total below paid_amount (300,000 < 400,000) -> rejected
        $this->actingAs($this->admin)->put(route('procurement.invoices.update', $pi->id), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+7 days')),
            'items' => [
                ['item_id' => $item->id, 'koli' => '1', 'quantity' => 6, 'unit_price' => 50000],
            ],
        ])->assertSessionHasErrors('items');
        $this->assertEquals(1000000.0, (float) $pi->fresh()->grand_total);

        // Full remaining payment 600,000 -> paid
        $this->actingAs($this->admin)->post(route('finance.cash-out.store'), [
            'payment_mode' => 'single',
            'account_id' => $this->cashAcc->id,
            'transaction_date' => date('Y-m-d'),
            'contact_id' => $this->supplier->id,
            'purchase_invoice_id' => $pi->id,
            'description' => 'Full AP',
            'items' => [['account_id' => $this->apAcc->id, 'amount' => 600000]],
        ])->assertRedirect(route('finance.index'));

        $this->assertEquals('paid', $pi->fresh()->status);

        // Attempt editing paid or cancelled invoice -> blocked
        $this->actingAs($this->admin)->put(route('procurement.invoices.update', $pi->id), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+7 days')),
            'items' => [
                ['item_id' => $item->id, 'koli' => '3', 'quantity' => 20, 'unit_price' => 50000],
            ],
        ])->assertSessionHas('error');

        $pi->update(['status' => 'cancelled']);
        $this->actingAs($this->admin)->put(route('procurement.invoices.update', $pi->id), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+7 days')),
            'items' => [
                ['item_id' => $item->id, 'koli' => '3', 'quantity' => 20, 'unit_price' => 50000],
            ],
        ])->assertSessionHas('error');

        $this->assertAllJournalsBalanced();
    }

    public function test_sales_return_with_koli_and_decimal_kg_and_negative_koli_rejection(): void
    {
        $item = Item::create([
            'code' => 'EDGE-SRET-01',
            'name' => 'Daging Retur Penjualan',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 90000,
            'selling_price' => 135000,
            'current_stock' => 0,
            'current_koli' => 0,
            'is_active' => true,
        ]);

        app(InventoryService::class)->recordStockMovement(
            $item->id,
            $this->warehouse->id,
            'OPENING_BALANCE',
            null,
            'INIT-SRET',
            'in',
            20.00,
            90000,
            'Init',
            date('Y-m-d'),
            3.00
        );

        $this->actingAs($this->admin)->post(route('sales.returns.store'), [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'return_date' => date('Y-m-d'),
            'refund_method' => 'potong_piutang',
            'items' => [
                ['item_id' => $item->id, 'koli' => '1.25 Bal', 'quantity' => 10.50, 'unit_price' => 135000],
            ],
        ])->assertRedirect();

        $item->refresh();
        $this->assertEquals(30.50, (float) $item->current_stock);
        $this->assertEquals(4.25, (float) $item->current_koli);
        $this->assertAllJournalsBalanced();

        // Negative koli must fail validation cleanly (never 500)
        $this->actingAs($this->admin)->post(route('sales.returns.store'), [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'return_date' => date('Y-m-d'),
            'refund_method' => 'potong_piutang',
            'items' => [
                ['item_id' => $item->id, 'koli' => '-1', 'quantity' => 5, 'unit_price' => 135000],
            ],
        ])->assertSessionHasErrors('items.0.koli');
    }

    public function test_extreme_fractional_kg_and_koli_across_so_do_si_direct_si_and_pos(): void
    {
        $item = Item::create([
            'code' => 'EDGE-FRAC-01',
            'name' => 'Daging Fractional',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 50000,
            'selling_price' => 123456.78,
            'current_stock' => 0,
            'current_koli' => 0,
            'is_active' => true,
        ]);

        app(InventoryService::class)->recordStockMovement(
            $item->id,
            $this->warehouse->id,
            'OPENING_BALANCE',
            null,
            'INIT-FRAC',
            'in',
            100.00,
            50000,
            'Init',
            date('Y-m-d'),
            20.00
        );

        $branch = Branch::firstOrCreate(
            ['code' => 'HO'],
            ['name' => 'Kantor Pusat', 'cash_account_id' => $this->cashAcc->id, 'is_main' => true, 'is_active' => true]
        );
        PosShift::create([
            'branch_id' => $branch->id,
            'user_id' => $this->admin->id,
            'cash_account_id' => $this->cashAcc->id,
            'shift_number' => 'SH-FRAC-1',
            'start_time' => now(),
            'starting_cash' => 0,
            'closing_cash_expected' => 0,
            'status' => 'open',
        ]);

        // 1. SO -> DO -> SI
        $this->actingAs($this->admin)->post(route('sales.so.store'), [
            'customer_id' => $this->customer->id,
            'order_date' => date('Y-m-d'),
            'items' => [
                ['item_id' => $item->id, 'koli' => '2.75 Bal', 'quantity' => 0.05, 'unit_price' => 123456.78],
            ],
        ])->assertRedirect(route('sales.so.index'));
        $so = SalesOrder::latest('id')->firstOrFail();
        $this->assertEquals(6172.84, (float) $so->subtotal);

        $this->actingAs($this->admin)->post(route('sales.do.store'), [
            'sales_order_id' => $so->id,
            'warehouse_id' => $this->warehouse->id,
            'delivery_date' => date('Y-m-d'),
            'items' => [
                ['item_id' => $item->id, 'koli' => '2.75 Bal', 'quantity' => 0.05],
            ],
        ])->assertRedirect(route('sales.do.index'));
        $do = DeliveryOrder::latest('id')->firstOrFail();

        $this->actingAs($this->admin)->post(route('sales.invoices.store'), [
            'sales_order_id' => $so->id,
            'delivery_order_id' => $do->id,
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d'),
            'items' => [
                ['item_id' => $item->id, 'koli' => '2.75 Bal', 'quantity' => 0.05, 'unit_price' => 123456.78],
            ],
        ])->assertRedirect(route('sales.invoices.index'));
        $siFlow = SalesInvoice::latest('id')->firstOrFail();
        $this->assertEquals(6172.84, (float) $siFlow->subtotal);
        $this->assertEquals('2.75 Bal', $siFlow->items()->firstOrFail()->koli);

        // 2. Direct SI
        $this->actingAs($this->admin)->post(route('sales.invoices.store'), [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d'),
            'items' => [
                ['item_id' => $item->id, 'koli' => '2.75 Bal', 'quantity' => 0.05, 'unit_price' => 123456.78],
            ],
        ])->assertRedirect(route('sales.invoices.index'));
        $siDirect = SalesInvoice::latest('id')->firstOrFail();
        $this->assertEquals(6172.84, (float) $siDirect->subtotal);

        // 3. POS
        $this->actingAs($this->admin)->postJson(route('pos.store'), [
            'warehouse_id' => $this->warehouse->id,
            'customer_id' => $this->customer->id,
            'payment_method' => 'cash',
            'account_id' => $this->cashAcc->id,
            'paid_amount' => 10000,
            'items' => [
                ['item_id' => $item->id, 'koli' => '2.75 Bal', 'quantity' => 0.05, 'unit_price' => 123456.78],
            ],
        ])->assertStatus(200)->assertJson([
            'success' => true,
            'invoice' => [
                'subtotal' => 6172.84,
                'grand_total' => 6172.84,
                'items' => [
                    ['item_id' => $item->id, 'quantity' => 0.05, 'koli' => '2.75', 'subtotal' => 6172.84],
                ],
            ],
        ]);

        $item->refresh();
        $this->assertEquals(99.85, (float) $item->current_stock);
        $this->assertEquals(11.75, (float) $item->current_koli);
        $this->assertAllJournalsBalanced();
    }

    public function test_direct_sales_invoice_with_mixed_bundle_service_and_physical_item_edit_twice_and_delete(): void
    {
        $phys = Item::create([
            'code' => 'MIX-PHYS',
            'name' => 'Daging Fisik',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 50000,
            'selling_price' => 100000,
            'current_stock' => 0,
            'current_koli' => 0,
            'is_active' => true,
        ]);
        $comp = Item::create([
            'code' => 'MIX-COMP',
            'name' => 'Komponen Paket',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 20000,
            'selling_price' => 40000,
            'current_stock' => 0,
            'current_koli' => 0,
            'is_active' => true,
        ]);
        $bundle = Item::create([
            'code' => 'MIX-BND',
            'name' => 'Paket Hemat',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'bundle',
            'purchase_price' => 0,
            'selling_price' => 90000,
            'current_stock' => 0,
            'current_koli' => 0,
            'is_active' => true,
        ]);
        $service = Item::create([
            'code' => 'MIX-SVC',
            'name' => 'Jasa Potong',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'service',
            'purchase_price' => 0,
            'selling_price' => 25000,
            'current_stock' => 0,
            'current_koli' => 0,
            'is_active' => true,
        ]);

        $bom = Bom::create([
            'item_id' => $bundle->id,
            'code' => 'BOM-MIX',
            'name' => 'BOM Paket',
            'yield_quantity' => 1,
            'is_active' => true,
        ]);
        BomItem::create([
            'bom_id' => $bom->id,
            'item_id' => $comp->id,
            'quantity' => 2,
            'unit_cost' => 20000,
        ]);

        $invService = app(InventoryService::class);
        $invService->recordStockMovement($phys->id, $this->warehouse->id, 'OPENING_BALANCE', null, 'INIT-P', 'in', 50.0, 50000, 'Init P', date('Y-m-d'), 10.0);
        $invService->recordStockMovement($comp->id, $this->warehouse->id, 'OPENING_BALANCE', null, 'INIT-C', 'in', 40.0, 20000, 'Init C', date('Y-m-d'), 0.0);

        $this->actingAs($this->admin)->post(route('sales.invoices.store'), [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d'),
            'items' => [
                ['item_id' => $phys->id, 'koli' => '2', 'quantity' => 10, 'unit_price' => 100000],
                ['item_id' => $bundle->id, 'koli' => '0', 'quantity' => 3, 'unit_price' => 90000],
                ['item_id' => $service->id, 'koli' => null, 'quantity' => 1, 'unit_price' => 25000],
            ],
        ])->assertRedirect(route('sales.invoices.index'));

        $si = SalesInvoice::latest('id')->firstOrFail();
        $this->assertEquals(40.0, (float) $phys->fresh()->current_stock);
        $this->assertEquals(8.0, (float) $phys->fresh()->current_koli);
        $this->assertEquals(34.0, (float) $comp->fresh()->current_stock);
        $this->assertAllJournalsBalanced();

        // Edit #1
        $this->actingAs($this->admin)->put(route('sales.invoices.update', $si->id), [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d'),
            'items' => [
                ['item_id' => $phys->id, 'koli' => '3.5', 'quantity' => 15.5, 'unit_price' => 100000],
                ['item_id' => $bundle->id, 'koli' => '0', 'quantity' => 5, 'unit_price' => 90000],
                ['item_id' => $service->id, 'koli' => null, 'quantity' => 2, 'unit_price' => 25000],
            ],
        ])->assertRedirect(route('sales.invoices.show', $si->id));

        $this->assertEquals(34.5, (float) $phys->fresh()->current_stock);
        $this->assertEquals(6.5, (float) $phys->fresh()->current_koli);
        $this->assertEquals(30.0, (float) $comp->fresh()->current_stock);
        $this->assertAllJournalsBalanced();

        // Edit #2 (also drops service item)
        $this->actingAs($this->admin)->put(route('sales.invoices.update', $si->id), [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d'),
            'items' => [
                ['item_id' => $phys->id, 'koli' => '1', 'quantity' => 5, 'unit_price' => 100000],
                ['item_id' => $bundle->id, 'koli' => '0', 'quantity' => 1, 'unit_price' => 90000],
            ],
        ])->assertRedirect(route('sales.invoices.show', $si->id));

        $this->assertEquals(45.0, (float) $phys->fresh()->current_stock);
        $this->assertEquals(9.0, (float) $phys->fresh()->current_koli);
        $this->assertEquals(38.0, (float) $comp->fresh()->current_stock);
        $this->assertAllJournalsBalanced();

        // Delete -> everything returns cleanly to initial state
        $this->actingAs($this->admin)->delete(route('sales.invoices.destroy', $si->id))
            ->assertRedirect(route('sales.invoices.index'));

        $this->assertEquals(50.0, (float) $phys->fresh()->current_stock);
        $this->assertEquals(10.0, (float) $phys->fresh()->current_koli);
        $this->assertEquals(40.0, (float) $comp->fresh()->current_stock);
        $this->assertEquals(0, StockLedger::where('reference_id', $si->id)->where('reference_type', 'like', 'DIRECT_SALES_INVOICE%')->where('type', 'out')->sum('quantity') - StockLedger::where('reference_id', $si->id)->where('reference_type', 'like', 'DIRECT_SALES_INVOICE%')->where('type', 'in')->sum('quantity'));
        $this->assertAllJournalsBalanced();
    }

    public function test_kg_alias_and_malformed_koli_validation_across_sales_and_pos(): void
    {
        $this->assertEquals(0.0, InventoryService::parseKoliValue('0'));
        $this->assertEquals(0.0, InventoryService::parseKoliValue(''));
        $this->assertEquals(0.0, InventoryService::parseKoliValue(null));
        $this->assertEquals(2.75, InventoryService::parseKoliValue('2.75 Bal'));

        foreach (['-1', '-2.5 Bal', 'abc', '  -3'] as $invalid) {
            try {
                InventoryService::parseKoliValue($invalid);
                $this->fail("Expected InvalidArgumentException for '{$invalid}'");
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }

        $item = Item::create([
            'code' => 'EDGE-KG-01',
            'name' => 'Daging KG Alias',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 50000,
            'selling_price' => 100000,
            'current_stock' => 100,
            'current_koli' => 20,
            'is_active' => true,
        ]);

        $branch = Branch::firstOrCreate(
            ['code' => 'HO'],
            ['name' => 'Kantor Pusat', 'cash_account_id' => $this->cashAcc->id, 'is_main' => true, 'is_active' => true]
        );
        PosShift::create([
            'branch_id' => $branch->id,
            'user_id' => $this->admin->id,
            'cash_account_id' => $this->cashAcc->id,
            'shift_number' => 'SH-KG-1',
            'start_time' => now(),
            'starting_cash' => 0,
            'closing_cash_expected' => 0,
            'status' => 'open',
        ]);

        // Sales Invoice with items.*.kg instead of items.*.quantity
        $this->actingAs($this->admin)->post(route('sales.invoices.store'), [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d'),
            'items' => [
                ['item_id' => $item->id, 'koli' => '1.5', 'kg' => 7.25, 'unit_price' => 100000],
            ],
        ])->assertRedirect(route('sales.invoices.index'));

        $si = SalesInvoice::latest('id')->firstOrFail();
        $this->assertEquals(7.25, (float) $si->items()->firstOrFail()->quantity);
        $this->assertEquals(725000.0, (float) $si->subtotal);

        // POS with items.*.kg instead of items.*.quantity
        $this->actingAs($this->admin)->postJson(route('pos.store'), [
            'warehouse_id' => $this->warehouse->id,
            'customer_id' => $this->customer->id,
            'payment_method' => 'cash',
            'account_id' => $this->cashAcc->id,
            'paid_amount' => 500000,
            'items' => [
                ['item_id' => $item->id, 'koli' => '0.5', 'kg' => 3.5, 'unit_price' => 100000],
            ],
        ])->assertStatus(200)->assertJson([
            'success' => true,
            'invoice' => [
                'subtotal' => 350000,
                'grand_total' => 350000,
            ],
        ]);

        // Malformed koli returns clean 422 on JSON endpoints (never 500)
        foreach (['-1', '-2.5 Bal', 'abc'] as $badKoli) {
            $this->actingAs($this->admin)->postJson(route('pos.store'), [
                'warehouse_id' => $this->warehouse->id,
                'customer_id' => $this->customer->id,
                'payment_method' => 'cash',
                'account_id' => $this->cashAcc->id,
                'paid_amount' => 500000,
                'items' => [
                    ['item_id' => $item->id, 'koli' => $badKoli, 'quantity' => 5, 'unit_price' => 100000],
                ],
            ])->assertStatus(422)->assertJsonValidationErrors('items.0.koli');

            $this->actingAs($this->admin)->postJson(route('sales.invoices.store'), [
                'customer_id' => $this->customer->id,
                'warehouse_id' => $this->warehouse->id,
                'invoice_date' => date('Y-m-d'),
                'due_date' => date('Y-m-d'),
                'items' => [
                    ['item_id' => $item->id, 'koli' => $badKoli, 'quantity' => 5, 'unit_price' => 100000],
                ],
            ])->assertStatus(422)->assertJsonValidationErrors('items.0.koli');

            $this->actingAs($this->admin)->postJson(route('procurement.invoices.store'), [
                'supplier_id' => $this->supplier->id,
                'warehouse_id' => $this->warehouse->id,
                'invoice_date' => date('Y-m-d'),
                'due_date' => date('Y-m-d'),
                'save_action' => 'draft',
                'items' => [
                    ['item_id' => $item->id, 'koli' => $badKoli, 'quantity' => 5, 'unit_price' => 50000],
                ],
            ])->assertStatus(422)->assertJsonValidationErrors('items.0.koli');
        }
    }

    public function test_migration_2026_12_05_000026_up_down_up_roundtrip_preserves_existing_rows(): void
    {
        $item = Item::create([
            'code' => 'MIG-ROUND-01',
            'name' => 'Mig Item',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 10000,
            'selling_price' => 20000,
            'is_active' => true,
        ]);

        foreach (['unpaid', 'partial', 'paid', 'cancelled'] as $idx => $status) {
            $invId = DB::table('purchase_invoices')->insertGetId([
                'invoice_number' => 'MIG-RT-'.$idx,
                'supplier_id' => $this->supplier->id,
                'warehouse_id' => $this->warehouse->id,
                'invoice_date' => '2026-12-01',
                'due_date' => '2026-12-10',
                'subtotal' => 100000,
                'tax_rate' => 0,
                'tax_amount' => 0,
                'grand_total' => 100000,
                'paid_amount' => $status === 'paid' ? 100000 : ($status === 'partial' ? 50000 : 0),
                'status' => $status,
                'created_by_id' => $this->admin->id,
                'created_at' => '2026-12-01 10:00:00',
                'updated_at' => '2026-12-01 10:00:00',
            ]);

            DB::table('purchase_invoice_items')->insert([
                'purchase_invoice_id' => $invId,
                'item_id' => $item->id,
                'quantity' => 10,
                'unit_price' => 10000,
                'subtotal' => 100000,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $migration = require base_path('database/migrations/2026_12_05_000026_add_confirmation_fields_to_purchase_invoices_table.php');
        $this->assertFalse($migration->withinTransaction);
        $migration->down();

        $this->assertFalse(Schema::hasColumn('purchase_invoices', 'warehouse_id'));
        $this->assertFalse(Schema::hasColumn('purchase_invoices', 'confirmed_at'));
        $this->assertFalse(Schema::hasColumn('purchase_invoices', 'confirmed_by_id'));

        $migration->up();

        $this->assertTrue(Schema::hasColumn('purchase_invoices', 'warehouse_id'));
        $this->assertTrue(Schema::hasColumn('purchase_invoices', 'confirmed_at'));
        $this->assertTrue(Schema::hasColumn('purchase_invoices', 'confirmed_by_id'));

        $this->assertNotNull(DB::table('purchase_invoices')->where('invoice_number', 'MIG-RT-0')->value('confirmed_at'));
        $this->assertNotNull(DB::table('purchase_invoices')->where('invoice_number', 'MIG-RT-1')->value('confirmed_at'));
        $this->assertNotNull(DB::table('purchase_invoices')->where('invoice_number', 'MIG-RT-2')->value('confirmed_at'));
        $this->assertNull(DB::table('purchase_invoices')->where('invoice_number', 'MIG-RT-3')->value('confirmed_at'));

        // Draft insert succeeds after round-trip
        $draftId = DB::table('purchase_invoices')->insertGetId([
            'invoice_number' => 'MIG-RT-DRAFT',
            'supplier_id' => $this->supplier->id,
            'invoice_date' => '2026-12-05',
            'due_date' => '2026-12-15',
            'subtotal' => 1000,
            'grand_total' => 1000,
            'status' => 'draft',
            'created_by_id' => $this->admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->assertGreaterThan(0, $draftId);
    }

    public function test_grn_store_validates_negative_malformed_koli_and_accepts_numeric_json_koli(): void
    {
        $item = Item::create([
            'code' => 'EDGE-GRN-KOLI',
            'name' => 'Daging GRN Koli',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 50000,
            'selling_price' => 80000,
            'current_stock' => 0,
            'current_koli' => 0,
            'is_active' => true,
        ]);

        foreach (['-1', '-2.5 Bal', 'abc'] as $badKoli) {
            $this->actingAs($this->admin)->postJson(route('procurement.grn.store'), [
                'purchase_order_id' => null,
                'supplier_id' => $this->supplier->id,
                'warehouse_id' => $this->warehouse->id,
                'receipt_date' => date('Y-m-d'),
                'items' => [
                    ['item_id' => $item->id, 'koli' => $badKoli, 'quantity' => 5, 'unit_cost' => 50000],
                ],
            ])->assertStatus(422)->assertJsonValidationErrors('items.0.koli');
        }

        // Numeric JSON koli is accepted cleanly
        $this->actingAs($this->admin)->postJson(route('procurement.grn.store'), [
            'purchase_order_id' => null,
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'receipt_date' => date('Y-m-d'),
            'items' => [
                ['item_id' => $item->id, 'koli' => 2.5, 'quantity' => 10, 'unit_cost' => 50000],
            ],
        ])->assertRedirect(route('procurement.grn.index'));

        $item->refresh();
        $this->assertEquals(10.0, (float) $item->current_stock);
        $this->assertEquals(2.5, (float) $item->current_koli);
        $this->assertAllJournalsBalanced();
    }

    public function test_direct_purchase_invoice_with_duplicate_item_lines_and_negative_old_stock_moving_average(): void
    {
        $item = Item::create([
            'code' => 'EDGE-DUP-LINE',
            'name' => 'Daging Duplicate Line',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 0,
            'selling_price' => 150000,
            'current_stock' => 0,
            'current_koli' => 0,
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)->post(route('procurement.invoices.store'), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+7 days')),
            'save_action' => 'confirm',
            'items' => [
                ['item_id' => $item->id, 'koli' => '1', 'quantity' => 10, 'unit_price' => 100000],
                ['item_id' => $item->id, 'koli' => '2', 'quantity' => 10, 'unit_price' => 120000],
            ],
        ])->assertRedirect(route('procurement.invoices.index'));

        $item->refresh();
        $this->assertEquals(20.0, (float) $item->current_stock);
        $this->assertEquals(3.0, (float) $item->current_koli);
        // Line 1 sets 10 @ 100k, Line 2 refreshes item -> ((10*100k)+(10*120k))/20 = 110k
        $this->assertEquals(110000.0, (float) $item->purchase_price);

        // Negative oldStock <= 0 falls back cleanly to incoming unit_price
        $negItem = Item::create([
            'code' => 'EDGE-NEG-STOCK',
            'name' => 'Daging Stok Negatif',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 50000,
            'selling_price' => 150000,
            'current_stock' => -5,
            'current_koli' => 0,
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)->post(route('procurement.invoices.store'), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+7 days')),
            'save_action' => 'confirm',
            'items' => [
                ['item_id' => $negItem->id, 'koli' => '1', 'quantity' => 10, 'unit_price' => 95000],
            ],
        ])->assertRedirect(route('procurement.invoices.index'));

        $negItem->refresh();
        $this->assertEquals(5.0, (float) $negItem->current_stock);
        $this->assertEquals(95000.0, (float) $negItem->purchase_price);
        $this->assertAllJournalsBalanced();
    }

    public function test_purchase_return_guards_draft_cancelled_invoices_koli_validation_and_fractional_rounding(): void
    {
        $item = Item::create([
            'code' => 'EDGE-PRET-FIX',
            'name' => 'Daging Retur Beli',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 100000,
            'selling_price' => 150000,
            'current_stock' => 0,
            'current_koli' => 0,
            'is_active' => true,
        ]);

        app(InventoryService::class)->recordStockMovement(
            $item->id,
            $this->warehouse->id,
            'OPENING_BALANCE',
            null,
            'INIT-PRET-FIX',
            'in',
            50.0,
            100000,
            'Init',
            date('Y-m-d'),
            10.0
        );

        // Create draft, cancelled, and unpaid PurchaseInvoices
        $this->actingAs($this->admin)->post(route('procurement.invoices.store'), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d'),
            'save_action' => 'draft',
            'items' => [['item_id' => $item->id, 'koli' => '1', 'quantity' => 5, 'unit_price' => 100000]],
        ]);
        $draftPi = PurchaseInvoice::latest('id')->firstOrFail();

        $this->actingAs($this->admin)->post(route('procurement.invoices.store'), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d'),
            'save_action' => 'confirm',
            'items' => [['item_id' => $item->id, 'koli' => '1', 'quantity' => 5, 'unit_price' => 100000]],
        ]);
        $cancelledPi = PurchaseInvoice::latest('id')->firstOrFail();
        $cancelledPi->update(['status' => 'cancelled']);

        $this->actingAs($this->admin)->post(route('procurement.invoices.store'), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d'),
            'save_action' => 'confirm',
            'items' => [['item_id' => $item->id, 'koli' => '1', 'quantity' => 5, 'unit_price' => 100000]],
        ]);
        $unpaidPi = PurchaseInvoice::latest('id')->firstOrFail();

        // returnCreate filters out draft and cancelled invoices
        $createResp = $this->actingAs($this->admin)->get(route('procurement.returns.create'));
        $createResp->assertStatus(200);
        $listedIds = $createResp->viewData('invoices')->pluck('id')->all();
        $this->assertNotContains($draftPi->id, $listedIds);
        $this->assertNotContains($cancelledPi->id, $listedIds);
        $this->assertContains($unpaidPi->id, $listedIds);

        // Negative/malformed koli returns clean 422 validation error (never 500)
        foreach (['-1', '-2.5 Bal', 'abc'] as $badKoli) {
            $this->actingAs($this->admin)->postJson(route('procurement.returns.store'), [
                'supplier_id' => $this->supplier->id,
                'warehouse_id' => $this->warehouse->id,
                'return_date' => date('Y-m-d'),
                'refund_method' => 'potong_hutang',
                'items' => [['item_id' => $item->id, 'koli' => $badKoli, 'quantity' => 5, 'unit_price' => 100000]],
            ])->assertStatus(422)->assertJsonValidationErrors('items.0.koli');
        }

        // potong_hutang against draft or cancelled invoice is rejected cleanly
        foreach ([$draftPi, $cancelledPi] as $blockedPi) {
            $originalStatus = $blockedPi->status;
            $this->actingAs($this->admin)->postJson(route('procurement.returns.store'), [
                'supplier_id' => $this->supplier->id,
                'warehouse_id' => $this->warehouse->id,
                'purchase_invoice_id' => $blockedPi->id,
                'return_date' => date('Y-m-d'),
                'refund_method' => 'potong_hutang',
                'items' => [['item_id' => $item->id, 'koli' => '0.5', 'quantity' => 2.5, 'unit_price' => 100000]],
            ])->assertStatus(422)->assertJsonValidationErrors('purchase_invoice_id');

            $blockedPi->refresh();
            $this->assertEquals($originalStatus, $blockedPi->status);
            $this->assertEquals(0.0, (float) $blockedPi->paid_amount);
        }

        // Multi-line fractional rounding (5 x 0.33 * 100.01) sums rounded line totals so journal balances cleanly
        $lines = array_fill(0, 5, [
            'item_id' => $item->id,
            'koli' => '0.5',
            'quantity' => 0.33,
            'unit_price' => 100.01,
        ]);

        $this->actingAs($this->admin)->post(route('procurement.returns.store'), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'return_date' => date('Y-m-d'),
            'refund_method' => 'potong_hutang',
            'items' => $lines,
        ])->assertRedirect();

        $pret = PurchaseReturn::latest('id')->firstOrFail();
        $this->assertEquals(165.00, (float) $pret->subtotal);
        $this->assertEquals(165.00, (float) $pret->grand_total);
        $this->assertAllJournalsBalanced();
    }

    public function test_po_print_and_do_print_render_without_relation_errors(): void
    {
        $item = Item::create([
            'code' => 'EDGE-PRINT-01',
            'name' => 'Daging Print',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 50000,
            'selling_price' => 100000,
            'current_stock' => 50,
            'current_koli' => 10,
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)->post(route('procurement.po.store'), [
            'supplier_id' => $this->supplier->id,
            'order_date' => date('Y-m-d'),
            'items' => [['item_id' => $item->id, 'koli' => '2', 'quantity' => 10, 'unit_price' => 50000]],
        ])->assertRedirect(route('procurement.po.index'));
        $po = PurchaseOrder::latest('id')->firstOrFail();

        $poPrintResp = $this->actingAs($this->admin)->get(route('procurement.po.print', $po->id));
        $poPrintResp->assertStatus(200);
        $poPrintResp->assertSee($po->po_number);
        $poPrintResp->assertSee($this->admin->name);

        $this->actingAs($this->admin)->post(route('sales.so.store'), [
            'customer_id' => $this->customer->id,
            'order_date' => date('Y-m-d'),
            'items' => [['item_id' => $item->id, 'koli' => '2', 'quantity' => 10.5, 'unit_price' => 100000]],
        ])->assertRedirect(route('sales.so.index'));
        $so = SalesOrder::latest('id')->firstOrFail();

        $this->actingAs($this->admin)->post(route('sales.do.store'), [
            'sales_order_id' => $so->id,
            'warehouse_id' => $this->warehouse->id,
            'delivery_date' => date('Y-m-d'),
            'items' => [['item_id' => $item->id, 'koli' => '2', 'quantity' => 10.5]],
        ])->assertRedirect(route('sales.do.index'));
        $do = DeliveryOrder::latest('id')->firstOrFail();

        $doPrintResp = $this->actingAs($this->admin)->get(route('sales.do.print', $do->id));
        $doPrintResp->assertStatus(200);
        $doPrintResp->assertSee($do->do_number);
        $doPrintResp->assertSee('10,5');
        $doPrintResp->assertSee($this->admin->name);
    }
}

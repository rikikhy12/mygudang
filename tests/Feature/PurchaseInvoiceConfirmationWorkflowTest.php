<?php

namespace Tests\Feature;

use App\Models\CashTransaction;
use App\Models\ChartOfAccount;
use App\Models\Contact;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Journal;
use App\Models\PurchaseInvoice;
use App\Models\StockLedger;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\FinancialReportService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseInvoiceConfirmationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Contact $supplier;

    protected Warehouse $warehouse;

    protected Warehouse $secondaryWarehouse;

    protected Unit $kgUnit;

    protected ItemCategory $category;

    protected ChartOfAccount $cashAcc;

    protected ChartOfAccount $invAcc;

    protected ChartOfAccount $unbilledGrnAcc;

    protected ChartOfAccount $apAcc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::where('email', 'admin@erp.local')->firstOrFail();
        $this->supplier = Contact::where('type', 'supplier')->firstOrFail();
        $this->warehouse = Warehouse::where('is_active', true)->firstOrFail();
        $this->secondaryWarehouse = Warehouse::create([
            'code' => 'WH-SEC',
            'name' => 'Gudang Cabang Kedua',
            'is_active' => true,
        ]);

        $this->kgUnit = Unit::firstOrCreate(['symbol' => 'Kg'], ['name' => 'Kilogram']);
        $this->cashAcc = ChartOfAccount::where('code', '1001')->firstOrFail();
        $this->invAcc = ChartOfAccount::where('code', '1201')->firstOrFail();
        $this->unbilledGrnAcc = ChartOfAccount::firstOrCreate(
            ['code' => '1301'],
            [
                'name' => 'Penerimaan Barang Belum Ditagih (Unbilled GRN)',
                'type' => 'asset',
                'normal_balance' => 'debit',
                'is_active' => true,
            ]
        );
        $this->apAcc = ChartOfAccount::where('code', '2001')->firstOrFail();

        $this->category = ItemCategory::create([
            'code' => 'CAT-R1-TEST',
            'name' => 'Bahan Baku R1 Test',
            'type' => 'finished_good',
            'inventory_account_id' => $this->invAcc->id,
        ]);
    }

    public function test_no_po_direct_grn_defers_ap_until_purchase_invoice_confirmation_and_settlement(): void
    {
        $item = Item::create([
            'code' => 'R1-MEAT-01',
            'name' => 'Daging Brisket Impor',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 95000,
            'selling_price' => 140000,
            'current_stock' => 0,
            'current_koli' => 0,
            'is_active' => true,
        ]);

        // 1. Direct GRN without PO (purchase_order_id = null)
        $grnResponse = $this->actingAs($this->admin)->post(route('procurement.grn.store'), [
            'purchase_order_id' => null,
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'receipt_date' => date('Y-m-d'),
            'delivery_note_number' => 'SJ-R1-001',
            'items' => [
                [
                    'item_id' => $item->id,
                    'koli' => '4 Bal',
                    'quantity' => 50.00,
                    'unit_cost' => 100000,
                ],
            ],
        ]);
        $grnResponse->assertRedirect(route('procurement.grn.index'));

        $grn = GoodsReceipt::latest('id')->firstOrFail();
        $this->assertNull($grn->purchase_order_id);
        $this->assertEquals('posted', $grn->status);

        $item->refresh();
        $this->assertEquals(50.00, (float) $item->current_stock);
        $this->assertEquals(4.00, (float) $item->current_koli);
        $this->assertEquals(100000.00, (float) $item->purchase_price);

        // GRN journal debits Inventory (1201) and credits Unbilled GRN (1301); COA 2001 balance stays 0
        $this->assertNotNull($grn->journal_id);
        $this->assertDatabaseHas('journal_entries', [
            'journal_id' => $grn->journal_id,
            'account_id' => $this->invAcc->id,
            'type' => 'debit',
            'amount' => 5000000,
        ]);
        $this->assertDatabaseHas('journal_entries', [
            'journal_id' => $grn->journal_id,
            'account_id' => $this->unbilledGrnAcc->id,
            'type' => 'credit',
            'amount' => 5000000,
        ]);
        $this->assertEquals(0.0, $this->apAcc->calculateBalance());

        // 2. Create Purchase Invoice linked to Direct GRN in DRAFT state
        $draftResponse = $this->actingAs($this->admin)->post(route('procurement.invoices.store'), [
            'supplier_id' => $this->supplier->id,
            'goods_receipt_id' => $grn->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+14 days')),
            'supplier_invoice_number' => 'INV-SUP-R1-001',
            'tax_rate' => 11,
            'save_action' => 'draft',
            'items' => [
                [
                    'item_id' => $item->id,
                    'koli' => '4 Bal',
                    'quantity' => 50.00,
                    'unit_price' => 100000,
                ],
            ],
        ]);

        $invoice = PurchaseInvoice::latest('id')->firstOrFail();
        $draftResponse->assertRedirect(route('procurement.invoices.show', $invoice->id));

        $this->assertEquals('draft', $invoice->status);
        $this->assertNull($invoice->journal_id);
        $this->assertNull($invoice->confirmed_at);
        $this->assertNull($invoice->confirmed_by_id);
        $this->assertEquals(5000000.00, (float) $invoice->subtotal);
        $this->assertEquals(550000.00, (float) $invoice->tax_amount);
        $this->assertEquals(5550000.00, (float) $invoice->grand_total);
        $this->assertEquals(0.0, $this->apAcc->calculateBalance());

        // Draft invoice must be excluded from AP Aging report
        $reportService = app(FinancialReportService::class);
        $draftAging = $reportService->getApAgingReport(date('Y-m-d'));
        $draftInvoiceIds = collect($draftAging['suppliers'])
            ->flatMap(fn (array $s): array => array_column($s['invoices'], 'id'))
            ->all();
        $this->assertNotContains($invoice->id, $draftInvoiceIds);

        // Cash-out payment against draft invoice must be rejected
        $draftPayResponse = $this->actingAs($this->admin)->post(route('finance.cash-out.store'), [
            'payment_mode' => 'single',
            'account_id' => $this->cashAcc->id,
            'transaction_date' => date('Y-m-d'),
            'contact_id' => $this->supplier->id,
            'purchase_invoice_id' => $invoice->id,
            'description' => 'Attempt pay draft AP invoice',
            'items' => [
                [
                    'account_id' => $this->apAcc->id,
                    'amount' => 5550000,
                ],
            ],
        ]);
        $draftPayResponse->assertSessionHasErrors('purchase_invoice_id');
        $this->assertEquals(0, CashTransaction::count());
        $this->assertEquals(0.0, (float) $invoice->fresh()->paid_amount);

        // 3. Confirm Purchase Invoice via POST /procurement/invoices/{invoice}/confirm
        $confirmResponse = $this->actingAs($this->admin)->post(route('procurement.invoices.confirm', $invoice->id));
        $confirmResponse->assertRedirect(route('procurement.invoices.show', $invoice->id));
        $confirmResponse->assertSessionHas('success');

        $invoice->refresh();
        $this->assertEquals('unpaid', $invoice->status);
        $this->assertNotNull($invoice->confirmed_at);
        $this->assertEquals($this->admin->id, $invoice->confirmed_by_id);
        $this->assertNotNull($invoice->journal_id);
        $this->assertEquals('PURCHASE_INVOICE', $invoice->journal->reference_type);

        $taxAcc = ChartOfAccount::where('code', '1103')->first() ?: ChartOfAccount::where('code', '2003')->firstOrFail();

        // Journal debits Unbilled GRN (1301) + PPN Masukan, credits Hutang Usaha (2001) for grand_total
        $this->assertDatabaseHas('journal_entries', [
            'journal_id' => $invoice->journal_id,
            'account_id' => $this->unbilledGrnAcc->id,
            'type' => 'debit',
            'amount' => 5000000,
        ]);
        $this->assertDatabaseHas('journal_entries', [
            'journal_id' => $invoice->journal_id,
            'account_id' => $taxAcc->id,
            'type' => 'debit',
            'amount' => 550000,
        ]);
        $this->assertDatabaseHas('journal_entries', [
            'journal_id' => $invoice->journal_id,
            'account_id' => $this->apAcc->id,
            'type' => 'credit',
            'amount' => 5550000,
        ]);

        // COA 2001 equals grand_total and Unbilled GRN 1301 nets back to 0
        $this->assertEquals(5550000.0, $this->apAcc->calculateBalance());
        $this->assertEquals(0.0, $this->unbilledGrnAcc->calculateBalance());

        // Invoice now appears in AP Aging report
        $confirmedAging = $reportService->getApAgingReport(date('Y-m-d'));
        $confirmedInvoiceIds = collect($confirmedAging['suppliers'])
            ->flatMap(fn (array $s): array => array_column($s['invoices'], 'id'))
            ->all();
        $this->assertContains($invoice->id, $confirmedInvoiceIds);

        // 4. Settle confirmed invoice via Finance Cash-Out
        $payResponse = $this->actingAs($this->admin)->post(route('finance.cash-out.store'), [
            'payment_mode' => 'single',
            'account_id' => $this->cashAcc->id,
            'transaction_date' => date('Y-m-d'),
            'contact_id' => $this->supplier->id,
            'purchase_invoice_id' => $invoice->id,
            'description' => 'Pelunasan tagihan AP terkonfirmasi',
            'items' => [
                [
                    'account_id' => $this->apAcc->id,
                    'amount' => 5550000,
                ],
            ],
        ]);
        $payResponse->assertRedirect(route('finance.index'));

        $invoice->refresh();
        $this->assertEquals('paid', $invoice->status);
        $this->assertEquals(5550000.00, (float) $invoice->paid_amount);
        $this->assertEquals(0.0, $this->apAcc->calculateBalance());
    }

    public function test_confirming_already_confirmed_purchase_invoice_is_idempotent(): void
    {
        $item = Item::create([
            'code' => 'R1-IDEM-01',
            'name' => 'Produk Idempotency',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 50000,
            'selling_price' => 80000,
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
                [
                    'item_id' => $item->id,
                    'koli' => '2',
                    'quantity' => 10.00,
                    'unit_price' => 50000,
                ],
            ],
        ]);

        $invoice = PurchaseInvoice::latest('id')->firstOrFail();

        // First confirmation
        $firstConfirm = $this->actingAs($this->admin)->post(route('procurement.invoices.confirm', $invoice->id));
        $firstConfirm->assertRedirect(route('procurement.invoices.show', $invoice->id));

        $invoice->refresh();
        $originalJournalId = $invoice->journal_id;
        $journalCountAfterFirst = Journal::count();
        $apBalanceAfterFirst = $this->apAcc->calculateBalance();

        $this->assertEquals(500000.0, $apBalanceAfterFirst);

        // Second confirmation attempt must not duplicate journal or alter COA 2001
        $secondConfirm = $this->actingAs($this->admin)->post(route('procurement.invoices.confirm', $invoice->id));
        $secondConfirm->assertSessionHas('error');

        $invoice->refresh();
        $this->assertEquals($originalJournalId, $invoice->journal_id);
        $this->assertEquals($journalCountAfterFirst, Journal::count());
        $this->assertEquals($apBalanceAfterFirst, $this->apAcc->calculateBalance());
    }

    public function test_duplicate_active_invoice_for_same_grn_is_rejected_and_cancelled_allows_reinvoice(): void
    {
        $item = Item::create([
            'code' => 'R1-DUP-01',
            'name' => 'Produk Duplikat GRN',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 75000,
            'selling_price' => 110000,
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
                    'item_id' => $item->id,
                    'koli' => '1',
                    'quantity' => 20.00,
                    'unit_cost' => 75000,
                ],
            ],
        ]);

        $grn = GoodsReceipt::latest('id')->firstOrFail();

        // First invoice (draft) for the GRN
        $this->actingAs($this->admin)->post(route('procurement.invoices.store'), [
            'supplier_id' => $this->supplier->id,
            'goods_receipt_id' => $grn->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+7 days')),
            'save_action' => 'draft',
            'items' => [
                [
                    'item_id' => $item->id,
                    'koli' => '1',
                    'quantity' => 20.00,
                    'unit_price' => 75000,
                ],
            ],
        ]);

        $firstInvoice = PurchaseInvoice::latest('id')->firstOrFail();

        // Second non-cancelled invoice for the same GRN must fail validation
        $dupResponse = $this->actingAs($this->admin)->post(route('procurement.invoices.store'), [
            'supplier_id' => $this->supplier->id,
            'goods_receipt_id' => $grn->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+7 days')),
            'save_action' => 'confirm',
            'items' => [
                [
                    'item_id' => $item->id,
                    'koli' => '1',
                    'quantity' => 20.00,
                    'unit_price' => 75000,
                ],
            ],
        ]);
        $dupResponse->assertSessionHasErrors('goods_receipt_id');

        // Cancel the first invoice -> GRN can now be re-invoiced
        $firstInvoice->update(['status' => 'cancelled']);

        $reinvoiceResponse = $this->actingAs($this->admin)->post(route('procurement.invoices.store'), [
            'supplier_id' => $this->supplier->id,
            'goods_receipt_id' => $grn->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+7 days')),
            'save_action' => 'confirm',
            'items' => [
                [
                    'item_id' => $item->id,
                    'koli' => '1',
                    'quantity' => 20.00,
                    'unit_price' => 75000,
                ],
            ],
        ]);
        $reinvoiceResponse->assertRedirect(route('procurement.invoices.index'));

        $secondInvoice = PurchaseInvoice::latest('id')->firstOrFail();
        $this->assertNotEquals($firstInvoice->id, $secondInvoice->id);
        $this->assertEquals('unpaid', $secondInvoice->status);
        $this->assertEquals(1500000.0, $this->apAcc->calculateBalance());
    }

    public function test_direct_ap_invoice_without_grn_draft_confirm_and_reconciles_stock_on_edit_and_delete(): void
    {
        $item = Item::create([
            'code' => 'R1-DIRECT-AP-01',
            'name' => 'Daging Direct AP Tanpa GRN',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 100000,
            'selling_price' => 150000,
            'current_stock' => 10.00,
            'current_koli' => 1.00,
            'is_active' => true,
        ]);

        // 1. Save Direct AP invoice (goods_receipt_id = null) as draft targeting secondaryWarehouse
        $this->actingAs($this->admin)->post(route('procurement.invoices.store'), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->secondaryWarehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+14 days')),
            'save_action' => 'draft',
            'items' => [
                [
                    'item_id' => $item->id,
                    'koli' => '2.5',
                    'quantity' => 25.00,
                    'unit_price' => 100000,
                ],
            ],
        ]);

        $invoice = PurchaseInvoice::latest('id')->firstOrFail();
        $this->assertNull($invoice->goods_receipt_id);
        $this->assertEquals('draft', $invoice->status);
        $this->assertEquals($this->secondaryWarehouse->id, $invoice->warehouse_id);
        $this->assertNull($invoice->journal_id);

        // Neither stock nor COA 2001 changes while draft
        $item->refresh();
        $this->assertEquals(10.00, (float) $item->current_stock);
        $this->assertEquals(1.00, (float) $item->current_koli);
        $this->assertEquals(0, StockLedger::where('reference_type', 'DIRECT_PURCHASE')->where('reference_id', $invoice->id)->count());
        $this->assertEquals(0.0, $this->apAcc->calculateBalance());

        // 2. Edit the draft invoice before confirmation (still no stock or journal)
        $this->actingAs($this->admin)->put(route('procurement.invoices.update', $invoice->id), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->secondaryWarehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+14 days')),
            'items' => [
                [
                    'item_id' => $item->id,
                    'koli' => '3',
                    'quantity' => 30.00,
                    'unit_price' => 100000,
                ],
            ],
        ])->assertRedirect(route('procurement.invoices.show', $invoice->id));

        $invoice->refresh();
        $item->refresh();
        $this->assertEquals('draft', $invoice->status);
        $this->assertNull($invoice->journal_id);
        $this->assertEquals(10.00, (float) $item->current_stock);
        $this->assertEquals(1.00, (float) $item->current_koli);

        // 3. Confirm Direct AP invoice -> records DIRECT_PURCHASE stock in secondaryWarehouse + AP 2001 journal
        $this->actingAs($this->admin)->post(route('procurement.invoices.confirm', $invoice->id))
            ->assertRedirect(route('procurement.invoices.show', $invoice->id));

        $invoice->refresh();
        $item->refresh();
        $this->assertEquals('unpaid', $invoice->status);
        $this->assertNotNull($invoice->journal_id);
        $this->assertEquals(40.00, (float) $item->current_stock);
        $this->assertEquals(4.00, (float) $item->current_koli);
        $this->assertEquals(3000000.0, $this->apAcc->calculateBalance());

        $this->assertDatabaseHas('stock_ledgers', [
            'item_id' => $item->id,
            'warehouse_id' => $this->secondaryWarehouse->id,
            'reference_type' => 'DIRECT_PURCHASE',
            'reference_id' => $invoice->id,
            'type' => 'in',
            'quantity' => 30.00,
            'koli' => 3.00,
        ]);

        // 4. Edit confirmed Direct AP invoice twice to verify stock reconciliation does not double-reverse
        $this->actingAs($this->admin)->put(route('procurement.invoices.update', $invoice->id), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->secondaryWarehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+14 days')),
            'items' => [
                [
                    'item_id' => $item->id,
                    'koli' => '2',
                    'quantity' => 20.00,
                    'unit_price' => 100000,
                ],
            ],
        ])->assertRedirect(route('procurement.invoices.show', $invoice->id));

        $item->refresh();
        $this->assertEquals(30.00, (float) $item->current_stock);
        $this->assertEquals(3.00, (float) $item->current_koli);
        $this->assertEquals(2000000.0, $this->apAcc->calculateBalance());

        $this->actingAs($this->admin)->put(route('procurement.invoices.update', $invoice->id), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->secondaryWarehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+14 days')),
            'items' => [
                [
                    'item_id' => $item->id,
                    'koli' => '1.5',
                    'quantity' => 15.00,
                    'unit_price' => 100000,
                ],
            ],
        ])->assertRedirect(route('procurement.invoices.show', $invoice->id));

        $item->refresh();
        $this->assertEquals(25.00, (float) $item->current_stock);
        $this->assertEquals(2.50, (float) $item->current_koli);
        $this->assertEquals(1500000.0, $this->apAcc->calculateBalance());
        $this->assertEquals(0.0, $this->unbilledGrnAcc->calculateBalance());

        // 5. Delete confirmed Direct AP invoice -> stock & AP balance return cleanly to initial state
        $this->actingAs($this->admin)->delete(route('procurement.invoices.destroy', $invoice->id))
            ->assertRedirect(route('procurement.invoices.index'));

        $item->refresh();
        $this->assertEquals(10.00, (float) $item->current_stock);
        $this->assertEquals(1.00, (float) $item->current_koli);
        $this->assertEquals(0.0, $this->apAcc->calculateBalance());
        $this->assertNull(PurchaseInvoice::find($invoice->id));
    }
}

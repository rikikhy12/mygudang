<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\CashTransaction;
use App\Models\ChartOfAccount;
use App\Models\Contact;
use App\Models\DeliveryOrder;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Journal;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\PosShift;
use App\Models\PurchaseInvoice;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\SalesOrder;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\FinancialReportService;
use App\Services\InventoryService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\MenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class InvoiceCancelRbacAndCashPrintTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Contact $customer;

    protected Contact $supplier;

    protected Warehouse $warehouse;

    protected Unit $kgUnit;

    protected ItemCategory $category;

    protected ChartOfAccount $cashAcc;

    protected ChartOfAccount $invAcc;

    protected ChartOfAccount $cogsAcc;

    protected ChartOfAccount $salesAcc;

    protected ChartOfAccount $expenseAcc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::where('email', 'admin@erp.local')->firstOrFail();
        $this->customer = Contact::where('type', 'customer')->firstOrFail();
        $this->supplier = Contact::where('type', 'supplier')->firstOrFail();
        $this->warehouse = Warehouse::where('is_active', true)->firstOrFail();
        $this->kgUnit = Unit::firstOrCreate(['symbol' => 'Kg'], ['name' => 'Kilogram']);
        $this->cashAcc = ChartOfAccount::where('code', '1001')->firstOrFail();
        $this->invAcc = ChartOfAccount::where('code', '1201')->firstOrFail();
        $this->cogsAcc = ChartOfAccount::where('code', '5001')->firstOrFail();
        $this->salesAcc = ChartOfAccount::where('code', '4001')->firstOrFail();
        $this->expenseAcc = ChartOfAccount::where('type', 'expense')->first()
            ?: ChartOfAccount::create([
                'code' => '6001',
                'name' => 'Beban Operasional',
                'type' => 'expense',
                'normal_balance' => 'debit',
                'is_active' => true,
            ]);

        $this->category = ItemCategory::create([
            'code' => 'CAT-CANCEL-RBAC',
            'name' => 'Kategori Test Cancel & RBAC',
            'type' => 'finished_good',
            'inventory_account_id' => $this->invAcc->id,
            'cogs_account_id' => $this->cogsAcc->id,
            'sales_account_id' => $this->salesAcc->id,
        ]);
    }

    public function test_direct_sales_invoice_cancel_restores_stock_posts_reversing_journal_and_excludes_from_reports(): void
    {
        $item = Item::create([
            'code' => 'CXL-SI-01',
            'name' => 'Daging Renderloin Cancel Test',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 80000,
            'selling_price' => 110000,
            'current_stock' => 0,
            'current_koli' => 0,
            'is_active' => true,
        ]);

        app(InventoryService::class)->recordStockMovement(
            $item->id,
            $this->warehouse->id,
            'OPENING',
            1,
            'OPN-CXL-01',
            'in',
            40.00,
            80000,
            'Stok awal cancel test',
            date('Y-m-d'),
            4.00
        );

        $this->actingAs($this->admin)->post(route('sales.invoices.store'), [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+7 days')),
            'tax_rate' => 0,
            'items' => [
                [
                    'item_id' => $item->id,
                    'koli' => 1,
                    'quantity' => 10,
                    'unit_price' => 110000,
                    'titipan' => 2000,
                ],
            ],
        ])->assertRedirect(route('sales.invoices.index'));

        $invoice = SalesInvoice::latest('id')->firstOrFail();
        $item->refresh();
        $this->assertEquals(30.00, (float) $item->current_stock);
        $this->assertEquals(3.00, (float) $item->current_koli);

        // Cancel invoice
        $cancelRes = $this->actingAs($this->admin)->post(route('sales.invoices.cancel', $invoice->id));
        $cancelRes->assertRedirect(route('sales.invoices.show', $invoice->id));

        $invoice->refresh();
        $item->refresh();
        $this->assertEquals('cancelled', $invoice->status);
        $this->assertEquals(0.0, (float) $invoice->remaining_balance);
        $this->assertEquals(40.00, (float) $item->current_stock);
        $this->assertEquals(4.00, (float) $item->current_koli);

        // Reversing journal exists and nets AR (1101) & Revenue to 0
        $reversingJournal = Journal::where('reference_type', 'SALES_INVOICE_CANCEL')
            ->where('reference_id', $invoice->id)
            ->firstOrFail();
        $this->assertTrue((bool) $reversingJournal->is_balanced);

        $reportService = app(FinancialReportService::class);
        $arAging = $reportService->getArAgingReport(date('Y-m-d'));
        $foundInAging = collect($arAging['customers'])
            ->flatMap(fn ($group) => $group['invoices'])
            ->contains(fn ($row) => $row['id'] === $invoice->id);
        $this->assertFalse($foundInAging);

        $arAccountId = ChartOfAccount::where('code', '1101')->value('id');
        $arGl = $reportService->getGeneralLedger($arAccountId, date('Y-01-01'), date('Y-m-d'));
        $this->assertEquals(0.0, round((float) $arGl['closing_balance'], 2));

        // Paying a cancelled invoice via Finance Cash-In must fail validation
        $cashInRes = $this->actingAs($this->admin)->post(route('finance.cash-in.store'), [
            'account_id' => $this->cashAcc->id,
            'transaction_date' => date('Y-m-d'),
            'contact_id' => $this->customer->id,
            'description' => 'Coba bayar faktur batal',
            'sales_invoice_id' => $invoice->id,
            'items' => [
                ['account_id' => ChartOfAccount::where('code', '1101')->value('id'), 'amount' => 100000],
            ],
        ]);
        $cashInRes->assertSessionHasErrors('sales_invoice_id');
    }

    public function test_do_based_sales_invoice_cancel_allows_reinvoicing_and_pos_cancel_restores_deposit(): void
    {
        $item = Item::create([
            'code' => 'CXL-DO-POS',
            'name' => 'Daging Ribeye DO/POS',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 90000,
            'selling_price' => 120000,
            'current_stock' => 0,
            'current_koli' => 0,
            'is_active' => true,
        ]);

        app(InventoryService::class)->recordStockMovement(
            $item->id,
            $this->warehouse->id,
            'OPENING',
            2,
            'OPN-CXL-02',
            'in',
            50.00,
            90000,
            'Stok awal DO/POS',
            date('Y-m-d'),
            5.00
        );

        // Create SO -> DO
        $this->actingAs($this->admin)->post(route('sales.so.store'), [
            'customer_id' => $this->customer->id,
            'order_date' => date('Y-m-d'),
            'items' => [
                ['item_id' => $item->id, 'koli' => 1, 'quantity' => 10, 'unit_price' => 120000, 'titipan' => 0],
            ],
        ])->assertRedirect(route('sales.so.index'));

        $so = SalesOrder::latest('id')->firstOrFail();

        $this->actingAs($this->admin)->post(route('sales.do.store'), [
            'sales_order_id' => $so->id,
            'warehouse_id' => $this->warehouse->id,
            'delivery_date' => date('Y-m-d'),
            'items' => [
                ['item_id' => $item->id, 'koli' => 1, 'quantity' => 10],
            ],
        ])->assertRedirect(route('sales.do.index'));

        $do = DeliveryOrder::latest('id')->firstOrFail();

        // Invoice DO
        $this->actingAs($this->admin)->post(route('sales.invoices.store'), [
            'delivery_order_id' => $do->id,
            'customer_id' => $this->customer->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+7 days')),
            'items' => [
                ['item_id' => $item->id, 'koli' => 1, 'quantity' => 10, 'unit_price' => 120000, 'titipan' => 0],
            ],
        ])->assertRedirect(route('sales.invoices.index'));

        $doInvoice = SalesInvoice::latest('id')->firstOrFail();
        $this->actingAs($this->admin)->post(route('sales.invoices.cancel', $doInvoice->id))
            ->assertRedirect(route('sales.invoices.show', $doInvoice->id));

        // DO must appear again in invoiceCreate openDeliveries & DO page
        $this->actingAs($this->admin)->get(route('sales.invoices.create'))
            ->assertStatus(200)
            ->assertSee($do->do_number);

        // Stock stayed out at 40 because DO delivery physically went out
        $this->assertEquals(40.00, (float) $item->fresh()->current_stock);

        // Topup customer deposit & do POS sale -> then cancel POS invoice
        $this->actingAs($this->admin)->post(route('finance.deposits.store'), [
            'contact_id' => $this->customer->id,
            'type' => 'customer',
            'transaction_type' => 'in',
            'amount' => 500000,
            'account_id' => $this->cashAcc->id,
            'notes' => 'Deposit untuk test cancel POS',
        ])->assertRedirect();

        $branch = Branch::firstOrCreate(
            ['code' => 'HO'],
            ['name' => 'Kantor Pusat', 'cash_account_id' => $this->cashAcc->id, 'is_main' => true, 'is_active' => true]
        );
        $shift = PosShift::create([
            'branch_id' => $branch->id,
            'user_id' => $this->admin->id,
            'cash_account_id' => $this->cashAcc->id,
            'shift_number' => 'SHIFT-CXL-01',
            'start_time' => now(),
            'starting_cash' => 100000,
            'closing_cash_expected' => 100000,
            'status' => 'open',
        ]);

        // POS sale of 2 kg @ 120.000 = 240.000 using deposit
        $this->actingAs($this->admin)->postJson(route('pos.store'), [
            'warehouse_id' => $this->warehouse->id,
            'customer_id' => $this->customer->id,
            'payment_method' => 'deposit',
            'account_id' => $this->cashAcc->id,
            'paid_amount' => 240000,
            'items' => [
                ['item_id' => $item->id, 'koli' => 1, 'quantity' => 2, 'unit_price' => 120000, 'titipan' => 0],
            ],
        ])->assertStatus(200);

        $posInvoice = SalesInvoice::latest('id')->firstOrFail();
        $this->assertEquals(260000.00, (float) $this->customer->getDepositBalance());
        $this->assertEquals(38.00, (float) $item->fresh()->current_stock);

        // Cancel POS invoice -> deposit & stock restored, shift totals recalculated
        $this->actingAs($this->admin)->post(route('sales.invoices.cancel', $posInvoice->id))
            ->assertRedirect(route('sales.invoices.show', $posInvoice->id));

        $this->assertEquals('cancelled', $posInvoice->fresh()->status);
        $this->assertEquals(500000.00, (float) $this->customer->getDepositBalance());
        $this->assertEquals(40.00, (float) $item->fresh()->current_stock);
        $shift->refresh();
        $this->assertEquals(0.0, (float) $shift->total_sales);
    }

    public function test_purchase_invoice_cancel_draft_direct_and_grn_reverses_stock_and_balanced_journals(): void
    {
        $item = Item::create([
            'code' => 'CXL-PI-01',
            'name' => 'Bahan Baku Cancel AP',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 50000,
            'selling_price' => 80000,
            'current_stock' => 0,
            'current_koli' => 0,
            'is_active' => true,
        ]);

        // 1. Draft purchase invoice cancel -> no stock/journal impact
        $this->actingAs($this->admin)->post(route('procurement.invoices.store'), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+14 days')),
            'save_action' => 'draft',
            'items' => [
                ['item_id' => $item->id, 'koli' => 1, 'quantity' => 5, 'unit_price' => 50000],
            ],
        ])->assertRedirect();

        $draftPi = PurchaseInvoice::latest('id')->firstOrFail();
        $this->assertEquals('draft', $draftPi->status);
        $this->actingAs($this->admin)->post(route('procurement.invoices.cancel', $draftPi->id))
            ->assertRedirect(route('procurement.invoices.show', $draftPi->id));
        $this->assertEquals('cancelled', $draftPi->fresh()->status);

        // 2. Direct confirmed purchase invoice -> adds stock & posts AP -> cancel reverses both
        $this->actingAs($this->admin)->post(route('procurement.invoices.store'), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+14 days')),
            'confirm_now' => '1',
            'items' => [
                ['item_id' => $item->id, 'koli' => 2, 'quantity' => 20, 'unit_price' => 50000],
            ],
        ])->assertRedirect();

        $directPi = PurchaseInvoice::latest('id')->firstOrFail();
        $this->assertEquals('unpaid', $directPi->status);
        $this->assertEquals(20.00, (float) $item->fresh()->current_stock);

        $this->actingAs($this->admin)->post(route('procurement.invoices.cancel', $directPi->id))
            ->assertRedirect(route('procurement.invoices.show', $directPi->id));

        $directPi->refresh();
        $this->assertEquals('cancelled', $directPi->status);
        $this->assertEquals(0.0, (float) $directPi->remaining_balance);
        $this->assertEquals(0.00, (float) $item->fresh()->current_stock);
        $this->assertNotNull(Journal::where('reference_type', 'PURCHASE_INVOICE_CANCEL')->where('reference_id', $directPi->id)->first());

        $apAging = app(FinancialReportService::class)->getApAgingReport(date('Y-m-d'));
        $foundAp = collect($apAging['suppliers'])
            ->flatMap(fn ($group) => $group['invoices'])
            ->contains(fn ($row) => $row['id'] === $directPi->id);
        $this->assertFalse($foundAp);

        // Cash-out against cancelled purchase invoice must fail validation
        $cashOutRes = $this->actingAs($this->admin)->post(route('finance.cash-out.store'), [
            'account_id' => $this->cashAcc->id,
            'transaction_date' => date('Y-m-d'),
            'contact_id' => $this->supplier->id,
            'description' => 'Coba bayar AP batal',
            'purchase_invoice_id' => $directPi->id,
            'items' => [
                ['account_id' => ChartOfAccount::where('code', '2001')->value('id'), 'amount' => 100000],
            ],
        ]);
        $cashOutRes->assertSessionHasErrors('purchase_invoice_id');

        // 3. GRN-based Purchase Invoice cancel -> clears AP & returns GRN to unbilled list
        $this->actingAs($this->admin)->post(route('procurement.grn.store'), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'receipt_date' => date('Y-m-d'),
            'delivery_note_number' => 'SJ-GRN-CXL',
            'items' => [
                ['item_id' => $item->id, 'koli' => 1, 'quantity' => 10, 'unit_cost' => 50000],
            ],
        ])->assertRedirect(route('procurement.grn.index'));

        $grn = GoodsReceipt::latest('id')->firstOrFail();

        $this->actingAs($this->admin)->post(route('procurement.invoices.store'), [
            'goods_receipt_id' => $grn->id,
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+14 days')),
            'confirm_now' => '1',
            'items' => [
                ['item_id' => $item->id, 'koli' => 1, 'quantity' => 10, 'unit_price' => 50000],
            ],
        ])->assertRedirect();

        $grnPi = PurchaseInvoice::latest('id')->firstOrFail();
        $this->actingAs($this->admin)->post(route('procurement.invoices.cancel', $grnPi->id))
            ->assertRedirect(route('procurement.invoices.show', $grnPi->id));

        $this->assertEquals('cancelled', $grnPi->fresh()->status);
        $this->assertEquals(10.00, (float) $item->fresh()->current_stock);
        $this->actingAs($this->admin)->get(route('procurement.invoices.create'))
            ->assertStatus(200)
            ->assertSee($grn->grn_number);
    }

    public function test_item_edit_and_uncheck_is_active_works_for_admin_and_backfilled_non_admin_roles(): void
    {
        $item = Item::create([
            'code' => 'EDIT-BRG-01',
            'name' => 'Barang Sebelum Edit',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 50000,
            'selling_price' => 70000,
            'is_active' => true,
        ]);

        // Test non-admin user with procurement role (seeded with granular master_items permissions)
        $procRole = Role::where('name', 'procurement')->firstOrFail();
        $procUser = User::create([
            'name' => 'Staf Pengadaan Hapi',
            'email' => 'hapi-test@mycrud.id',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
        $procUser->roles()->attach($procRole->id);

        $this->assertTrue($procUser->hasPermission('view_master_items'));
        $this->assertTrue($procUser->hasPermission('edit_master_items'));

        $this->actingAs($procUser)->get(route('items.edit', $item->id))->assertStatus(200);

        // Submit update with is_active = 0 (simulating unchecked checkbox + hidden input)
        $this->actingAs($procUser)->put(route('items.update', $item->id), [
            'code' => 'EDIT-BRG-01',
            'name' => 'Barang Sudah Diedit',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 55000,
            'selling_price' => 80000,
            'allow_change_price' => '0',
            'is_active' => '0',
        ])->assertRedirect(route('items.index'));

        $item->refresh();
        $this->assertEquals('Barang Sudah Diedit', $item->name);
        $this->assertFalse((bool) $item->is_active);

        // Run backfill migration logic on legacy roles (manage_master -> full CRUD; view_master -> view + print)
        $legacyManagerRole = Role::create(['name' => 'legacy_manager', 'display_name' => 'Legacy Manager']);
        $manageMasterPermId = Permission::firstOrCreate(
            ['name' => 'manage_master'],
            ['display_name' => 'Manage Master Legacy', 'group_name' => 'Master Data']
        )->id;
        $legacyManagerRole->permissions()->attach($manageMasterPermId);

        $legacyViewerRole = Role::create(['name' => 'legacy_viewer', 'display_name' => 'Legacy Viewer']);
        $viewMasterPermId = Permission::firstOrCreate(
            ['name' => 'view_master'],
            ['display_name' => 'View Master Legacy', 'group_name' => 'Master Data']
        )->id;
        $legacyViewerRole->permissions()->attach($viewMasterPermId);

        $migration = require database_path('migrations/2026_12_05_000028_sync_granular_crud_permissions.php');
        $migration->up();

        $this->assertTrue($legacyManagerRole->permissions()->where('name', 'edit_master_items')->exists());
        $this->assertTrue($legacyManagerRole->permissions()->where('name', 'view_master_brands')->exists());
        $this->assertTrue($legacyViewerRole->permissions()->where('name', 'view_master_items')->exists());
        $this->assertFalse($legacyViewerRole->permissions()->where('name', 'edit_master_items')->exists());
    }

    public function test_dynamic_rbac_crud_enforces_module_permissions_and_menu_visibility(): void
    {
        $customRole = Role::create([
            'name' => 'custom_supervisor',
            'display_name' => 'Supervisor Kustom',
        ]);
        $supervisor = User::create([
            'name' => 'Budi Supervisor',
            'email' => 'supervisor@mygudang.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
        $supervisor->roles()->attach($customRole->id);

        // Grant via RoleController::update (exactly how /roles/{id}/edit works)
        $permIds = Permission::whereIn('name', [
            'view_master_brands',
            'create_master_brands',
            'edit_master_brands',
            'view_system_users',
            'view_sales_invoices',
        ])->pluck('id')->all();

        $this->actingAs($this->admin)->put(route('roles.update', $customRole->id), [
            'display_name' => 'Supervisor Kustom Updated',
            'permissions' => $permIds,
        ])->assertRedirect(route('roles.index'));

        // Allowed routes return 200
        $this->actingAs($supervisor)->get(route('brands.index'))->assertStatus(200);
        $this->actingAs($supervisor)->get(route('users.index'))->assertStatus(200);
        $this->actingAs($supervisor)->get(route('sales.invoices.index'))->assertStatus(200);

        // Can create & edit Brand, but CANNOT delete Brand (403)
        $this->actingAs($supervisor)->post(route('brands.store'), [
            'code' => 'BRD-RBAC',
            'name' => 'Brand RBAC Test',
            'is_active' => '1',
        ])->assertRedirect(route('brands.index'));
        $brand = Brand::where('code', 'BRD-RBAC')->firstOrFail();

        $this->actingAs($supervisor)->get(route('brands.edit', $brand->id))->assertStatus(200);
        $this->actingAs($supervisor)->delete(route('brands.destroy', $brand->id))->assertStatus(403);

        // Cannot create Sales Invoice or access Roles without permission (403)
        $this->actingAs($supervisor)->get(route('sales.invoices.create'))->assertStatus(403);
        $this->actingAs($supervisor)->get(route('roles.index'))->assertStatus(403);

        // Sidebar Menu::isAccessibleBy follows DB permissions (users visible via view_system_users, roles hidden)
        $this->seed(MenuSeeder::class);
        $usersMenu = Menu::where('route', 'users.index')->firstOrFail();
        $rolesMenu = Menu::where('route', 'roles.index')->firstOrFail();
        $this->assertTrue($usersMenu->isAccessibleBy($supervisor));
        $this->assertFalse($rolesMenu->isAccessibleBy($supervisor));
    }

    public function test_cash_out_print_renders_compact_third_a4_while_faktur_remains_full_a4(): void
    {
        $this->actingAs($this->admin)->post(route('finance.cash-out.store'), [
            'account_id' => $this->cashAcc->id,
            'transaction_date' => date('Y-m-d'),
            'contact_id' => $this->supplier->id,
            'reference_no' => 'REF-KAS-01',
            'description' => 'Biaya BBM Pengiriman Harian',
            'items' => [
                [
                    'account_id' => $this->expenseAcc->id,
                    'amount' => 150000,
                    'notes' => 'Solar truk pengiriman pagi',
                ],
            ],
        ])->assertRedirect(route('finance.index'));

        $cashTrx = CashTransaction::latest('id')->firstOrFail();

        $printCashRes = $this->actingAs($this->admin)->get(route('finance.print', $cashTrx->id));
        $printCashRes->assertStatus(200);
        $printCashRes->assertSee('max-height: 92mm');
        $printCashRes->assertSee('Format Ringkas 1/3 A4');
        $printCashRes->assertSee('Biaya BBM Pengiriman Harian');
        $printCashRes->assertSee('Solar truk pengiriman pagi');
        $printCashRes->assertSee('150.000');

        // Invoice prints stay on full A4 layout (.page-container)
        $item = Item::create([
            'code' => 'A4-CHK-01',
            'name' => 'Barang Check Print A4',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'service',
            'purchase_price' => 0,
            'selling_price' => 100000,
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)->post(route('sales.invoices.store'), [
            'customer_id' => $this->customer->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+7 days')),
            'items' => [
                ['item_id' => $item->id, 'quantity' => 1, 'unit_price' => 100000, 'titipan' => 0],
            ],
        ])->assertRedirect(route('sales.invoices.index'));

        $salesInv = SalesInvoice::latest('id')->firstOrFail();
        $invPrintRes = $this->actingAs($this->admin)->get(route('sales.invoices.print', $salesInv->id));
        $invPrintRes->assertStatus(200);
        $invPrintRes->assertSee('page-container');
        $invPrintRes->assertDontSee('max-height: 92mm');
    }

    public function test_all_transactions_cancel_and_lock_when_next_stage_exists(): void
    {
        $item = Item::create([
            'code' => 'LOCK-TX-01',
            'name' => 'Barang Lock Cancel Test',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 50000,
            'selling_price' => 80000,
            'current_stock' => 0,
            'current_koli' => 0,
            'is_active' => true,
        ]);

        // 1. GRN -> Purchase Invoice locks GRN cancel; cancelling Invoice unlocks GRN cancel & reverses stock + journal
        $this->actingAs($this->admin)->post(route('procurement.grn.store'), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'receipt_date' => date('Y-m-d'),
            'delivery_note_number' => 'SJ-LOCK-01',
            'items' => [['item_id' => $item->id, 'koli' => 2, 'quantity' => 20, 'unit_cost' => 50000]],
        ])->assertRedirect(route('procurement.grn.index'));

        $grn = GoodsReceipt::latest('id')->firstOrFail();
        $this->assertEquals(20.0, (float) $item->fresh()->current_stock);

        $this->actingAs($this->admin)->post(route('procurement.invoices.store'), [
            'goods_receipt_id' => $grn->id,
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+7 days')),
            'save_action' => 'confirm',
            'items' => [['item_id' => $item->id, 'koli' => 2, 'quantity' => 20, 'unit_price' => 50000]],
        ])->assertRedirect();

        $pi = PurchaseInvoice::latest('id')->firstOrFail();

        // Attempting to cancel GRN while PI is active must be LOCKED
        $this->actingAs($this->admin)->post(route('procurement.grn.cancel', $grn->id))
            ->assertSessionHas('error');
        $this->assertNotEquals('cancelled', $grn->fresh()->status);

        // Cancel PI first -> then GRN cancel succeeds and reverses stock back to 0
        $this->actingAs($this->admin)->post(route('procurement.invoices.cancel', $pi->id))->assertRedirect();
        $this->actingAs($this->admin)->post(route('procurement.grn.cancel', $grn->id))
            ->assertSessionHas('success');
        $this->assertEquals('cancelled', $grn->fresh()->status);
        $this->assertEquals(0.0, (float) $item->fresh()->current_stock);

        // 2. SO -> DO locks SO cancel; cancelling DO restores stock & unlocks SO cancel
        app(InventoryService::class)->recordStockMovement($item->id, $this->warehouse->id, 'OPENING', 99, 'OPN-LK', 'in', 30, 50000, 'Init', date('Y-m-d'), 3);

        $this->actingAs($this->admin)->post(route('sales.so.store'), [
            'customer_id' => $this->customer->id,
            'order_date' => date('Y-m-d'),
            'items' => [['item_id' => $item->id, 'koli' => 1, 'quantity' => 10, 'unit_price' => 80000, 'titipan' => 0]],
        ])->assertRedirect(route('sales.so.index'));
        $so = SalesOrder::latest('id')->firstOrFail();

        $this->actingAs($this->admin)->post(route('sales.do.store'), [
            'sales_order_id' => $so->id,
            'warehouse_id' => $this->warehouse->id,
            'delivery_date' => date('Y-m-d'),
            'items' => [['item_id' => $item->id, 'koli' => 1, 'quantity' => 10]],
        ])->assertRedirect(route('sales.do.index'));
        $do = DeliveryOrder::latest('id')->firstOrFail();
        $this->assertEquals(20.0, (float) $item->fresh()->current_stock);

        // SO locked because DO is active
        $this->actingAs($this->admin)->post(route('sales.so.cancel', $so->id))
            ->assertSessionHas('error');
        $this->assertNotEquals('cancelled', $so->fresh()->status);

        // Cancel DO -> stock returns to 30, then SO cancel succeeds
        $this->actingAs($this->admin)->post(route('sales.do.cancel', $do->id))
            ->assertSessionHas('success');
        $this->assertEquals('cancelled', $do->fresh()->status);
        $this->assertEquals(30.0, (float) $item->fresh()->current_stock);

        $this->actingAs($this->admin)->post(route('sales.so.cancel', $so->id))
            ->assertSessionHas('success');
        $this->assertEquals('cancelled', $so->fresh()->status);

        // 3. Cash transaction cancel voids transaction and posts reversing journal
        $this->actingAs($this->admin)->post(route('finance.cash-out.store'), [
            'account_id' => $this->cashAcc->id,
            'transaction_date' => date('Y-m-d'),
            'description' => 'Biaya test cancel kas',
            'items' => [['account_id' => $this->expenseAcc->id, 'amount' => 75000]],
        ])->assertRedirect(route('finance.index'));
        $trx = CashTransaction::latest('id')->firstOrFail();

        $this->actingAs($this->admin)->post(route('finance.cancel', $trx->id))
            ->assertSessionHas('success');
        $this->assertEquals('void', $trx->fresh()->status);
        $this->assertNotNull(Journal::where('reference_type', 'CASH_CANCEL')->where('reference_id', $trx->id)->first());
    }

    public function test_pos_and_ar_invoice_block_negative_stock_and_stock_card_sorts_ascending(): void
    {
        $item = Item::create([
            'code' => 'NO-MINUS-01',
            'name' => 'Daging Validasi Non-Minus',
            'category_id' => $this->category->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 60000,
            'selling_price' => 90000,
            'current_stock' => 0,
            'current_koli' => 0,
            'is_active' => true,
        ]);

        // 1. AR Direct Invoice with 0 stock must be blocked (validation error)
        $arZero = $this->actingAs($this->admin)->post(route('sales.invoices.store'), [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+7 days')),
            'items' => [['item_id' => $item->id, 'quantity' => 5, 'unit_price' => 90000, 'titipan' => 0]],
        ]);
        $arZero->assertSessionHasErrors('items');
        $this->assertEquals(0.0, (float) $item->fresh()->current_stock);

        // 2. POS checkout with 0 stock must be blocked with 422 JSON
        $branch = Branch::firstOrCreate(
            ['code' => 'HO'],
            ['name' => 'Kantor Pusat', 'cash_account_id' => $this->cashAcc->id, 'is_main' => true, 'is_active' => true]
        );
        PosShift::create([
            'branch_id' => $branch->id,
            'user_id' => $this->admin->id,
            'cash_account_id' => $this->cashAcc->id,
            'shift_number' => 'SHIFT-NOMINUS-01',
            'start_time' => now(),
            'starting_cash' => 100000,
            'closing_cash_expected' => 100000,
            'status' => 'open',
        ]);

        $posZero = $this->actingAs($this->admin)->postJson(route('pos.store'), [
            'warehouse_id' => $this->warehouse->id,
            'customer_id' => $this->customer->id,
            'payment_method' => 'cash',
            'account_id' => $this->cashAcc->id,
            'paid_amount' => 450000,
            'items' => [['item_id' => $item->id, 'quantity' => 5, 'unit_price' => 90000, 'titipan' => 0]],
        ]);
        $posZero->assertStatus(422)->assertJson(['success' => false]);

        // 3. Add 10 kg stock on Day 1, sell 4 kg on Day 2 -> Stock Card must render ascending (Day 1 before Day 2)
        $invSvc = app(InventoryService::class);
        $invSvc->recordStockMovement($item->id, $this->warehouse->id, 'OPENING', 1, 'REF-DAY1', 'in', 10, 60000, 'Masuk Awal', '2026-12-01', 2);
        $invSvc->recordStockMovement($item->id, $this->warehouse->id, 'DIRECT_SALES_INVOICE', 2, 'REF-DAY2', 'out', 4, 60000, 'Keluar Jual', '2026-12-05', 1);

        // Trying to sell 7 kg when only 6 kg left must also fail
        $this->actingAs($this->admin)->postJson(route('pos.store'), [
            'warehouse_id' => $this->warehouse->id,
            'customer_id' => $this->customer->id,
            'payment_method' => 'cash',
            'account_id' => $this->cashAcc->id,
            'paid_amount' => 700000,
            'items' => [['item_id' => $item->id, 'quantity' => 7, 'unit_price' => 90000, 'titipan' => 0]],
        ])->assertStatus(422);

        $cardRes = $this->actingAs($this->admin)->get(route('items.stock-card', $item->id));
        $cardRes->assertStatus(200);
        $cardRes->assertSeeInOrder(['REF-DAY1', 'REF-DAY2']);

        $movRes = $this->actingAs($this->admin)->get(route('inventory.movements', ['item_id' => $item->id]));
        $movRes->assertStatus(200);
        $movRes->assertSeeInOrder(['REF-DAY1', 'REF-DAY2']);
    }
}

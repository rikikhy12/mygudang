<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ChartOfAccount;
use App\Models\Contact;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\PrintLayout;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ReportsCompanyAuditAndPrintBuilderTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Contact $customer;

    protected Contact $supplier;

    protected Warehouse $warehouse;

    protected Unit $kgUnit;

    protected Item $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::where('email', 'admin@erp.local')->firstOrFail();
        $this->customer = Contact::where('type', 'customer')->firstOrFail();
        $this->supplier = Contact::where('type', 'supplier')->firstOrFail();
        $this->warehouse = Warehouse::where('is_active', true)->firstOrFail();
        $this->kgUnit = Unit::firstOrCreate(['symbol' => 'Kg'], ['name' => 'Kilogram']);

        $invAcc = ChartOfAccount::where('code', '1201')->firstOrFail();
        $cogsAcc = ChartOfAccount::where('code', '5001')->firstOrFail();
        $salesAcc = ChartOfAccount::where('code', '4001')->firstOrFail();

        $cat = ItemCategory::create([
            'code' => 'CAT-RPT-TEST',
            'name' => 'Kategori Report Test',
            'type' => 'finished_good',
            'inventory_account_id' => $invAcc->id,
            'cogs_account_id' => $cogsAcc->id,
            'sales_account_id' => $salesAcc->id,
        ]);

        $this->item = Item::create([
            'code' => 'RPT-ITEM-01',
            'name' => 'Daging Report Test',
            'category_id' => $cat->id,
            'unit_id' => $this->kgUnit->id,
            'item_type' => 'finished_good',
            'purchase_price' => 80000,
            'selling_price' => 100000,
            'current_stock' => 0,
            'current_koli' => 0,
            'is_active' => true,
        ]);

        app(InventoryService::class)->recordStockMovement(
            $this->item->id,
            $this->warehouse->id,
            'OPENING',
            1,
            'OPN-RPT-01',
            'in',
            100,
            80000,
            'Stok awal report test',
            date('Y-m-d'),
            10
        );
    }

    public function test_operational_reports_and_print_blades_render_with_titipan_purchases_grn_and_payments(): void
    {
        // Create Sales Invoice with titipan
        $this->actingAs($this->admin)->post(route('sales.invoices.store'), [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+7 days')),
            'items' => [
                ['item_id' => $this->item->id, 'koli' => 2, 'quantity' => 10, 'unit_price' => 100000, 'titipan' => 2500],
            ],
        ])->assertRedirect(route('sales.invoices.index'));

        // Create GRN + Purchase Invoice
        $this->actingAs($this->admin)->post(route('procurement.grn.store'), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'receipt_date' => date('Y-m-d'),
            'delivery_note_number' => 'SJ-RPT-01',
            'items' => [
                ['item_id' => $this->item->id, 'koli' => 1, 'quantity' => 15, 'unit_cost' => 80000],
            ],
        ])->assertRedirect(route('procurement.grn.index'));

        $this->actingAs($this->admin)->post(route('procurement.invoices.store'), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+14 days')),
            'save_action' => 'confirm',
            'items' => [
                ['item_id' => $this->item->id, 'koli' => 1, 'quantity' => 10, 'unit_price' => 80000],
            ],
        ])->assertRedirect(route('procurement.invoices.index'));

        // Create Cash Out payment
        $cashAcc = ChartOfAccount::where('code', '1001')->firstOrFail();
        $expAcc = ChartOfAccount::where('type', 'expense')->first() ?: $cashAcc;
        $this->actingAs($this->admin)->post(route('finance.cash-out.store'), [
            'account_id' => $cashAcc->id,
            'transaction_date' => date('Y-m-d'),
            'contact_id' => $this->supplier->id,
            'description' => 'Pembayaran Operasional Report',
            'items' => [
                ['account_id' => $expAcc->id, 'amount' => 250000],
            ],
        ])->assertRedirect(route('finance.index'));

        // 1. Sales Detail & Titipan Report + Print
        $this->actingAs($this->admin)->get(route('sales.reports.detail-titipan'))
            ->assertStatus(200)
            ->assertSee('Daging Report Test')
            ->assertSee('25.000'); // 10 * 2.500 titipan
        $this->actingAs($this->admin)->get(route('sales.reports.detail-titipan.print'))
            ->assertStatus(200)
            ->assertSee('LAPORAN PENJUALAN DETAIL &amp; TITIPAN', false)
            ->assertSee('25.000');

        // 2. Purchases Report + Print
        $this->actingAs($this->admin)->get(route('procurement.reports.purchases'))
            ->assertStatus(200)
            ->assertSee('800.000');
        $this->actingAs($this->admin)->get(route('procurement.reports.purchases.print'))
            ->assertStatus(200)
            ->assertSee('LAPORAN PEMBELIAN');

        // 3. GRN Report + Print
        $this->actingAs($this->admin)->get(route('procurement.reports.grn'))
            ->assertStatus(200)
            ->assertSee('SJ-RPT-01');
        $this->actingAs($this->admin)->get(route('procurement.reports.grn.print'))
            ->assertStatus(200)
            ->assertSee('LAPORAN PENERIMAAN BARANG (GRN)');

        // 4. Payments Report + Print
        $this->actingAs($this->admin)->get(route('finance.reports.payments'))
            ->assertStatus(200)
            ->assertSee('Pembayaran Operasional Report');
        $this->actingAs($this->admin)->get(route('finance.reports.payments.print'))
            ->assertStatus(200)
            ->assertSee('LAPORAN PEMBAYARAN &amp; MUTASI KAS', false);
    }

    public function test_company_settings_audit_logs_and_print_builder_work_with_rbac(): void
    {
        // Company Settings update & reflect in print header
        $this->actingAs($this->admin)->put(route('settings.update'), [
            'company_name' => 'PT RIZAL DAGING NUSANTARA',
            'company_tagline' => 'Distributor Daging Segar',
            'company_address' => 'Jl. Raya Cikupa No. 99',
            'company_phone' => '021-99887766',
            'company_email' => 'finance@rizaldaging.id',
        ])->assertRedirect(route('settings.index'));

        $this->assertEquals('PT RIZAL DAGING NUSANTARA', Setting::get('company_name'));

        // Audit logs recorded automatically on Setting update
        $this->assertTrue(AuditLog::where('module', 'Pengaturan Perusahaan')->exists());
        $this->actingAs($this->admin)->get(route('audit-logs.index'))
            ->assertStatus(200)
            ->assertSee('Pengaturan Perusahaan');

        $log = AuditLog::latest('id')->firstOrFail();
        $this->actingAs($this->admin)->getJson(route('audit-logs.show', $log->id))
            ->assertStatus(200)
            ->assertJsonStructure(['id', 'user', 'action', 'module', 'ip_address']);

        // Print Builder Studio, Save, Activate, Sample Data & Render
        $this->actingAs($this->admin)->get(route('print-builder.index', ['doc' => 'sales_invoice']))
            ->assertStatus(200)
            ->assertSee('Print Builder Studio');

        $layout = PrintLayout::where('doc_type', 'sales_invoice')->firstOrFail();
        $this->actingAs($this->admin)->putJson(route('print-builder.update', $layout->id), [
            'name' => 'Faktur Half A4 Custom',
            'paper_size' => 'HALF_A4',
            'orientation' => 'landscape',
            'page_width' => 210,
            'page_height' => 148,
            'margin_top' => 5,
            'margin_right' => 7,
            'margin_bottom' => 5,
            'margin_left' => 7,
            'font_family' => 'GT Walsheim Pro, Inter, sans-serif',
            'elements' => $layout->elements,
        ])->assertStatus(200)->assertJson(['success' => true]);

        // Create a sales invoice and render it through Print Builder
        $this->actingAs($this->admin)->post(route('sales.invoices.store'), [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+7 days')),
            'items' => [
                ['item_id' => $this->item->id, 'koli' => 1, 'quantity' => 5, 'unit_price' => 100000, 'titipan' => 1000],
            ],
        ])->assertRedirect();

        $inv = SalesInvoice::latest('id')->firstOrFail();
        $this->actingAs($this->admin)->get(route('print-builder.print', ['docType' => 'sales_invoice', 'id' => $inv->id]))
            ->assertStatus(200)
            ->assertSee('PT RIZAL DAGING NUSANTARA')
            ->assertSee($inv->invoice_number);

        // RBAC blocks unauthorized user on settings, audit logs, print builder, and reports
        $noPermRole = Role::create(['name' => 'no_perm_test', 'display_name' => 'No Perm']);
        $limitedUser = User::create([
            'name' => 'User Terbatas',
            'email' => 'limited@mygudang.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
        $limitedUser->roles()->attach($noPermRole->id);

        $this->actingAs($limitedUser)->get(route('settings.index'))->assertStatus(403);
        $this->actingAs($limitedUser)->get(route('audit-logs.index'))->assertStatus(403);
        $this->actingAs($limitedUser)->get(route('print-builder.index'))->assertStatus(403);
        $this->actingAs($limitedUser)->get(route('sales.reports.detail-titipan'))->assertStatus(403);
    }
}

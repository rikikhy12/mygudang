<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $modules = [
            'Master Data' => [
                'master_coa' => 'Chart of Accounts (COA)',
                'master_categories' => 'Kategori & GL Setting',
                'master_items' => 'Master Barang & Jasa',
                'master_brands' => 'Master Merk (Brand)',
                'master_contacts' => 'Supplier & Customer',
                'master_branches' => 'Master Cabang',
                'master_warehouses' => 'Master Gudang',
                'beginning_balances' => 'Saldo Awal Sistem',
            ],
            'Procurement (Pembelian)' => [
                'procurement_pr' => 'Purchase Requisition (PR)',
                'procurement_po' => 'Purchase Order (PO)',
                'procurement_grn' => 'Penerimaan Barang (GRN)',
                'procurement_invoices' => 'Tagihan Supplier (AP)',
                'procurement_returns' => 'Retur Pembelian',
            ],
            'Sales (Penjualan)' => [
                'sales_pos' => 'Terminal Kasir (POS)',
                'sales_so' => 'Sales Order (SO)',
                'sales_do' => 'Surat Jalan (DO)',
                'sales_invoices' => 'Faktur Penjualan (AR)',
                'sales_returns' => 'Retur Penjualan',
                'sales_reports' => 'Laporan Penjualan & Komisi',
            ],
            'Manufacturing & Produksi' => [
                'manufacturing_bom' => 'Bill of Materials (BOM)',
                'manufacturing_routing' => 'Routing Proses Produksi',
                'manufacturing_wo' => 'Work Orders (SPK Produksi)',
            ],
            'Inventory & Stok' => [
                'inventory_stock' => 'Saldo Stok Gudang',
                'inventory_ledger' => 'Kartu Stok (Ledger)',
                'inventory_adjustments' => 'Stock Opname',
                'inventory_transfers' => 'Transfer Gudang',
            ],
            'Aset Tetap (Fixed Assets)' => [
                'fixed_assets' => 'Daftar Aset Tetap',
                'assets_depreciation' => 'Penyusutan Otomatis',
            ],
            'Finance & Kas Bank' => [
                'finance_cash' => 'Mutasi Kas & Bank',
                'finance_deposits' => 'Deposit Customer & Supplier',
                'finance_cash_in' => 'Kas Masuk (Cash In)',
                'finance_cash_out' => 'Kas Keluar (Cash Out)',
                'finance_transfers' => 'Transfer Kas / Bank',
            ],
            'Accounting & Laporan' => [
                'accounting_journals' => 'Jurnal Umum (Manual)',
                'accounting_gl' => 'Buku Besar (GL)',
                'accounting_trial_balance' => 'Neraca Saldo (Trial)',
                'accounting_profit_loss' => 'Laba Rugi (P&L)',
                'accounting_balance_sheet' => 'Neraca (Balance Sheet)',
                'accounting_ar_aging' => 'Aging Piutang (AR)',
                'accounting_ap_aging' => 'Aging Hutang (AP)',
            ],
            'Sistem & Keamanan' => [
                'system_users' => 'Kelola User',
                'system_roles' => 'Role & Hak Akses',
                'system_maintenance' => 'Backup & Reset Transaksi',
            ],
        ];

        $actions = [
            'view' => 'Lihat',
            'create' => 'Tambah',
            'edit' => 'Ubah',
            'delete' => 'Hapus',
            'print' => 'Cetak',
        ];

        $allPermissionIds = [];
        $permIdsByName = [];

        foreach ($modules as $groupName => $modList) {
            foreach ($modList as $modKey => $label) {
                foreach ($actions as $act => $actLabel) {
                    $pName = "{$act}_{$modKey}";
                    $perm = Permission::firstOrCreate(
                        ['name' => $pName],
                        [
                            'display_name' => "{$actLabel} {$label}",
                            'group_name' => $groupName,
                        ]
                    );
                    $allPermissionIds[] = $perm->id;
                    $permIdsByName[$pName] = $perm->id;
                }
            }
        }

        $adminRole = Role::where('name', 'admin')->first();
        if ($adminRole && $allPermissionIds !== []) {
            $adminRole->permissions()->syncWithoutDetaching($allPermissionIds);
        }

        // Map legacy coarse permissions -> granular CRUD modules
        $legacyDomains = [
            'master' => [
                'manage' => ['manage_master'],
                'view' => ['view_master'],
                'modules' => [
                    'master_coa',
                    'master_categories',
                    'master_items',
                    'master_brands',
                    'master_contacts',
                    'master_branches',
                    'master_warehouses',
                    'beginning_balances',
                ],
            ],
            'procurement' => [
                'manage' => ['manage_procurement'],
                'view' => ['view_procurement'],
                'modules' => [
                    'procurement_pr',
                    'procurement_po',
                    'procurement_grn',
                    'procurement_invoices',
                    'procurement_returns',
                ],
            ],
            'sales' => [
                'manage' => ['manage_sales'],
                'view' => ['view_sales'],
                'modules' => [
                    'sales_pos',
                    'sales_so',
                    'sales_do',
                    'sales_invoices',
                    'sales_returns',
                    'sales_reports',
                ],
            ],
            'inventory' => [
                'manage' => ['manage_inventory'],
                'view' => ['view_inventory'],
                'modules' => [
                    'inventory_stock',
                    'inventory_ledger',
                    'inventory_adjustments',
                    'inventory_transfers',
                ],
            ],
            'assets' => [
                'manage' => ['manage_assets'],
                'view' => ['view_assets'],
                'modules' => [
                    'fixed_assets',
                    'assets_depreciation',
                ],
            ],
            'finance' => [
                'manage' => ['manage_finance'],
                'view' => ['view_finance'],
                'modules' => [
                    'finance_cash',
                    'finance_deposits',
                    'finance_cash_in',
                    'finance_cash_out',
                    'finance_transfers',
                ],
            ],
            'accounting' => [
                'manage' => ['manage_accounting'],
                'view' => ['view_accounting', 'view_reports'],
                'modules' => [
                    'accounting_journals',
                    'accounting_gl',
                    'accounting_trial_balance',
                    'accounting_profit_loss',
                    'accounting_balance_sheet',
                    'accounting_ar_aging',
                    'accounting_ap_aging',
                ],
            ],
            'users' => [
                'manage' => ['manage_users'],
                'view' => [],
                'modules' => [
                    'system_users',
                    'system_roles',
                    'system_maintenance',
                ],
            ],
        ];

        $roles = Role::with('permissions')->where('name', '!=', 'admin')->get();
        foreach ($roles as $role) {
            $existingNames = $role->permissions->pluck('name')->all();
            $toAttach = [];

            foreach ($legacyDomains as $domain) {
                $hasManage = count(array_intersect($existingNames, $domain['manage'])) > 0;
                $hasView = count(array_intersect($existingNames, $domain['view'])) > 0;

                if (! $hasManage && ! $hasView) {
                    continue;
                }

                // Determine if role already has granular permissions in this domain
                $hasAnyGranularInDomain = false;
                foreach ($domain['modules'] as $modKey) {
                    foreach (array_keys($actions) as $act) {
                        if (in_array("{$act}_{$modKey}", $existingNames, true)) {
                            $hasAnyGranularInDomain = true;
                            break 2;
                        }
                    }
                }

                $targetActions = $hasManage ? array_keys($actions) : ['view', 'print'];

                foreach ($domain['modules'] as $modKey) {
                    $moduleAlreadyConfigured = false;
                    foreach (array_keys($actions) as $act) {
                        if (in_array("{$act}_{$modKey}", $existingNames, true)) {
                            $moduleAlreadyConfigured = true;
                            break;
                        }
                    }

                    if ($hasAnyGranularInDomain && $moduleAlreadyConfigured) {
                        continue;
                    }

                    foreach ($targetActions as $act) {
                        $permName = "{$act}_{$modKey}";
                        if (isset($permIdsByName[$permName])) {
                            $toAttach[] = $permIdsByName[$permName];
                        }
                    }
                }
            }

            if ($toAttach !== []) {
                $role->permissions()->syncWithoutDetaching(array_unique($toAttach));
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Non-destructive permission catalog sync
    }
};

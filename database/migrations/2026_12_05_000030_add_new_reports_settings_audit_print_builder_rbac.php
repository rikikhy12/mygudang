<?php

use App\Models\Menu;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $newModules = [
            'Sales (Penjualan)' => [
                'sales_titipan_report' => 'Laporan Penjualan Detail & Titipan',
            ],
            'Procurement (Pembelian)' => [
                'procurement_reports' => 'Laporan Pembelian & Penerimaan Barang',
            ],
            'Finance & Kas Bank' => [
                'finance_payment_report' => 'Laporan Pembayaran Kas & Bank',
            ],
            'Sistem & Keamanan' => [
                'system_company' => 'Pengaturan Perusahaan',
                'system_audit_logs' => 'Audit Log Aktivitas',
                'system_print_builder' => 'Print Builder (Desain Cetakan)',
            ],
        ];

        $actions = [
            'view' => 'Lihat',
            'create' => 'Tambah',
            'edit' => 'Ubah',
            'delete' => 'Hapus',
            'print' => 'Cetak',
        ];

        $allPermIds = [];
        foreach ($newModules as $groupName => $modList) {
            foreach ($modList as $modKey => $label) {
                foreach ($actions as $act => $actLabel) {
                    $perm = Permission::firstOrCreate(
                        ['name' => "{$act}_{$modKey}"],
                        [
                            'display_name' => "{$actLabel} {$label}",
                            'group_name' => $groupName,
                        ]
                    );
                    $allPermIds[] = $perm->id;
                }
            }
        }

        $adminRole = Role::where('name', 'admin')->first();
        if ($adminRole && $allPermIds !== []) {
            $adminRole->permissions()->syncWithoutDetaching($allPermIds);
        }

        // Also grant relevant report views to finance, sales, procurement roles
        $roleMap = [
            'sales' => ['view_sales_titipan_report', 'print_sales_titipan_report'],
            'procurement' => ['view_procurement_reports', 'print_procurement_reports'],
            'finance' => [
                'view_sales_titipan_report', 'print_sales_titipan_report',
                'view_procurement_reports', 'print_procurement_reports',
                'view_finance_payment_report', 'print_finance_payment_report',
            ],
        ];
        foreach ($roleMap as $roleName => $permNames) {
            $role = Role::where('name', $roleName)->first();
            if ($role) {
                $ids = Permission::whereIn('name', $permNames)->pluck('id')->all();
                if ($ids !== []) {
                    $role->permissions()->syncWithoutDetaching($ids);
                }
            }
        }

        // Register dynamic sidebar menus idempotently
        $menusToAdd = [
            [
                'name' => 'Lap. Penjualan Detail & Titipan',
                'section' => 'Sales (Penjualan)',
                'route' => 'sales.reports.detail-titipan',
                'icon' => 'bi-bar-chart-line-fill',
                'permission_name' => 'view_sales_titipan_report',
                'order' => 47,
            ],
            [
                'name' => 'Laporan Pembelian',
                'section' => 'Procurement (Pembelian)',
                'route' => 'procurement.reports.purchases',
                'icon' => 'bi-receipt',
                'permission_name' => 'view_procurement_reports',
                'order' => 36,
            ],
            [
                'name' => 'Laporan Penerimaan Barang',
                'section' => 'Procurement (Pembelian)',
                'route' => 'procurement.reports.grn',
                'icon' => 'bi-box-arrow-in-down',
                'permission_name' => 'view_procurement_reports',
                'order' => 37,
            ],
            [
                'name' => 'Laporan Pembayaran',
                'section' => 'Finance & Kas Bank',
                'route' => 'finance.reports.payments',
                'icon' => 'bi-wallet2',
                'permission_name' => 'view_finance_payment_report',
                'order' => 76,
            ],
            [
                'name' => 'Pengaturan Perusahaan',
                'section' => 'Sistem & Keamanan',
                'route' => 'settings.index',
                'icon' => 'bi-building',
                'permission_name' => 'view_system_company',
                'order' => 91,
            ],
            [
                'name' => 'Print Builder',
                'section' => 'Sistem & Keamanan',
                'route' => 'print-builder.index',
                'icon' => 'bi-printer',
                'permission_name' => 'view_system_print_builder',
                'order' => 92,
            ],
            [
                'name' => 'Audit Log Aktivitas',
                'section' => 'Sistem & Keamanan',
                'route' => 'audit-logs.index',
                'icon' => 'bi-clock-history',
                'permission_name' => 'view_system_audit_logs',
                'order' => 93,
            ],
        ];

        foreach ($menusToAdd as $m) {
            Menu::firstOrCreate(
                ['route' => $m['route']],
                array_merge($m, ['is_active' => true])
            );
        }
    }

    public function down(): void
    {
        Menu::whereIn('route', [
            'sales.reports.detail-titipan',
            'procurement.reports.purchases',
            'procurement.reports.grn',
            'finance.reports.payments',
            'settings.index',
            'print-builder.index',
            'audit-logs.index',
        ])->delete();
    }
};

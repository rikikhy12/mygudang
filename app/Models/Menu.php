<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

class Menu extends Model
{
    protected $fillable = [
        'parent_id',
        'name',
        'section',
        'route',
        'url',
        'icon',
        'badge',
        'badge_color',
        'permission_name',
        'order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('app_sidebar_menus_v2'));
        static::deleted(fn () => Cache::forget('app_sidebar_menus_v2'));
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Menu::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Menu::class, 'parent_id')->where('is_active', true)->orderBy('order');
    }

    public function getResolvedUrlAttribute(): string
    {
        if ($this->route && Route::has($this->route)) {
            return route($this->route);
        }

        return $this->url ?: '#';
    }

    public function isActiveRoute(): bool
    {
        if (! $this->route) {
            return false;
        }

        if (request()->routeIs($this->route)) {
            return true;
        }

        // If route is resource index (e.g. sales.so.index or items.index), match resource prefix (sales.so.*, items.*)
        if (str_ends_with($this->route, '.index')) {
            $prefix = substr($this->route, 0, -6);

            return request()->routeIs($prefix.'.*');
        }

        return request()->routeIs($this->route.'.*');
    }

    /**
     * Map menu route to its corresponding granular permission names.
     *
     * @return array<int, string>
     */
    public function getRequiredPermissions(): array
    {
        if ($this->permission_name && $this->permission_name !== 'role:admin') {
            return [$this->permission_name];
        }

        $routeMap = [
            // Master Data
            'items.index' => ['view_master_items'],
            'coa.index' => ['view_master_coa'],
            'categories.index' => ['view_master_categories'],
            'contacts.index' => ['view_master_contacts'],
            'warehouses.index' => ['view_master_warehouses'],
            'branches.index' => ['view_master_branches'],
            'brands.index' => ['view_master_brands'],
            'accounting.beginning-balances.index' => ['view_beginning_balances'],

            // Procurement (Pembelian)
            'procurement.pr.index' => ['view_procurement_pr'],
            'procurement.po.index' => ['view_procurement_po'],
            'procurement.grn.index' => ['view_procurement_grn'],
            'procurement.invoices.index' => ['view_procurement_invoices'],
            'procurement.returns.index' => ['view_procurement_returns'],

            // Sales (Penjualan)
            'pos.index' => ['view_sales_pos'],
            'sales.so.index' => ['view_sales_so'],
            'sales.do.index' => ['view_sales_do'],
            'sales.invoices.index' => ['view_sales_invoices'],
            'sales.returns.index' => ['view_sales_returns'],
            'sales.reports.sales-summary' => ['view_sales_reports'],
            'sales.reports.commissions' => ['view_sales_reports'],
            'sales.reports.detail-titipan' => ['view_sales_titipan_report'],

            // Procurement Reports
            'procurement.reports.purchases' => ['view_procurement_reports'],
            'procurement.reports.grn' => ['view_procurement_reports'],

            // Manufacturing & Produksi
            'manufacturing.boms.index' => ['view_manufacturing_bom'],
            'manufacturing.routings.index' => ['view_manufacturing_routing'],
            'manufacturing.work_orders.index' => ['view_manufacturing_wo'],

            // Inventory & Stok
            'inventory.overview' => ['view_inventory_stock'],
            'inventory.movements' => ['view_inventory_ledger'],
            'inventory.adjustments.index' => ['view_inventory_adjustments'],
            'inventory.transfers.index' => ['view_inventory_transfers'],

            // Fixed Assets
            'assets.index' => ['view_fixed_assets'],
            'assets.depreciation' => ['view_assets_depreciation'],

            // Finance & Kas Bank
            'finance.index' => ['view_finance_cash'],
            'finance.deposits.index' => ['view_finance_deposits'],
            'finance.deposits.customer' => ['view_finance_deposits'],
            'finance.deposits.supplier' => ['view_finance_deposits'],
            'finance.cash-in.create' => ['view_finance_cash_in', 'create_finance_cash_in'],
            'finance.cash-out.create' => ['view_finance_cash_out', 'create_finance_cash_out'],
            'finance.transfer.create' => ['view_finance_transfers', 'create_finance_transfers'],
            'finance.reports.payments' => ['view_finance_payment_report'],

            // Accounting & Laporan
            'accounting.journals.index' => ['view_accounting_journals'],
            'accounting.reports.general-ledger' => ['view_accounting_gl'],
            'accounting.reports.trial-balance' => ['view_accounting_trial_balance'],
            'accounting.reports.profit-loss' => ['view_accounting_profit_loss'],
            'accounting.reports.balance-sheet' => ['view_accounting_balance_sheet'],
            'accounting.reports.ar-aging' => ['view_accounting_ar_aging'],
            'accounting.reports.ap-aging' => ['view_accounting_ap_aging'],

            // Sistem & Keamanan
            'users.index' => ['view_system_users'],
            'roles.index' => ['view_system_roles'],
            'settings.index' => ['view_system_company'],
            'print-builder.index' => ['view_system_print_builder'],
            'audit-logs.index' => ['view_system_audit_logs'],
            'maintenance.index' => ['view_system_maintenance'],
        ];

        return $routeMap[$this->route] ?? [];
    }

    /**
     * Backward-compatible primary permission getter.
     */
    public function getRequiredPermission(): ?string
    {
        return $this->getRequiredPermissions()[0] ?? null;
    }

    /**
     * Check if a given user can see this menu item.
     */
    public function isAccessibleBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        // Superadmin always sees all menus
        if ($user->hasRole('admin')) {
            return true;
        }

        $perms = $this->getRequiredPermissions();
        if ($perms !== []) {
            foreach ($perms as $perm) {
                if ($user->hasPermission($perm)) {
                    return true;
                }
            }

            return false;
        }

        if ($this->permission_name === 'role:admin') {
            return false;
        }

        return true;
    }
}

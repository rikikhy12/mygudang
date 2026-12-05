<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $indexes = [
            ['stock_ledgers', ['item_id', 'warehouse_id', 'transaction_date'], 'idx_sl_item_wh_date'],
            ['stock_ledgers', ['transaction_date', 'id'], 'idx_sl_date_id'],
            ['sales_invoices', ['invoice_date', 'status'], 'idx_si_date_status'],
            ['purchase_invoices', ['invoice_date', 'status'], 'idx_pi_date_status'],
            ['journals', ['transaction_date', 'status'], 'idx_jrn_date_status'],
            ['journal_items', ['account_id', 'journal_id'], 'idx_ji_acc_jrn'],
            ['items', ['is_active', 'item_type'], 'idx_items_active_type'],
            ['menus', ['parent_id', 'is_active', 'order'], 'idx_menus_tree'],
        ];

        foreach ($indexes as [$table, $columns, $name]) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            try {
                Schema::table($table, function (Blueprint $blueprint) use ($columns, $name): void {
                    $blueprint->index($columns, $name);
                });
            } catch (Throwable $e) {
                // Index may already exist
            }
        }
    }

    public function down(): void
    {
        $indexes = [
            ['stock_ledgers', 'idx_sl_item_wh_date'],
            ['stock_ledgers', 'idx_sl_date_id'],
            ['sales_invoices', 'idx_si_date_status'],
            ['purchase_invoices', 'idx_pi_date_status'],
            ['journals', 'idx_jrn_date_status'],
            ['journal_items', 'idx_ji_acc_jrn'],
            ['items', 'idx_items_active_type'],
            ['menus', 'idx_menus_tree'],
        ];

        foreach ($indexes as [$table, $name]) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            try {
                Schema::table($table, function (Blueprint $blueprint) use ($name): void {
                    $blueprint->dropIndex($name);
                });
            } catch (Throwable $e) {
                // Ignore if already dropped
            }
        }
    }
};

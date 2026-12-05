<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (! Schema::hasTable('purchase_invoices')) {
            return;
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE purchase_invoices MODIFY COLUMN status VARCHAR(30) NOT NULL DEFAULT 'unpaid'");
        } else {
            Schema::disableForeignKeyConstraints();
            try {
                Schema::table('purchase_invoices', function (Blueprint $table): void {
                    $table->string('status', 30)->default('unpaid')->change();
                });
            } finally {
                Schema::enableForeignKeyConstraints();
            }
        }

        Schema::table('purchase_invoices', function (Blueprint $table): void {
            if (! Schema::hasColumn('purchase_invoices', 'warehouse_id')) {
                $table->foreignId('warehouse_id')->nullable()->after('goods_receipt_id')->constrained('warehouses')->nullOnDelete();
            }

            if (! Schema::hasColumn('purchase_invoices', 'confirmed_at')) {
                $table->timestamp('confirmed_at')->nullable()->after('status');
            }

            if (! Schema::hasColumn('purchase_invoices', 'confirmed_by_id')) {
                $table->foreignId('confirmed_by_id')->nullable()->after('confirmed_at')->constrained('users')->nullOnDelete();
            }
        });

        DB::table('purchase_invoices')
            ->whereIn('status', ['unpaid', 'partial', 'paid'])
            ->whereNull('confirmed_at')
            ->update(['confirmed_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('purchase_invoices')) {
            return;
        }

        Schema::disableForeignKeyConstraints();
        try {
            Schema::table('purchase_invoices', function (Blueprint $table): void {
                if (Schema::hasColumn('purchase_invoices', 'confirmed_by_id')) {
                    $table->dropConstrainedForeignId('confirmed_by_id');
                }

                if (Schema::hasColumn('purchase_invoices', 'confirmed_at')) {
                    $table->dropColumn('confirmed_at');
                }

                if (Schema::hasColumn('purchase_invoices', 'warehouse_id')) {
                    $table->dropConstrainedForeignId('warehouse_id');
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};

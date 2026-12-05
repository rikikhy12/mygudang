<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (Schema::hasTable('sales_order_items') && ! Schema::hasColumn('sales_order_items', 'titipan')) {
            Schema::table('sales_order_items', function (Blueprint $table): void {
                $table->decimal('titipan', 15, 2)->default(0)->after('unit_price');
            });
        }

        if (Schema::hasTable('delivery_order_items') && ! Schema::hasColumn('delivery_order_items', 'titipan')) {
            Schema::table('delivery_order_items', function (Blueprint $table): void {
                $table->decimal('titipan', 15, 2)->default(0)->after('unit_cost');
            });
        }

        if (Schema::hasTable('sales_invoice_items') && ! Schema::hasColumn('sales_invoice_items', 'titipan')) {
            Schema::table('sales_invoice_items', function (Blueprint $table): void {
                $table->decimal('titipan', 15, 2)->default(0)->after('unit_price');
            });
        }

        if (Schema::hasTable('sales_return_items') && ! Schema::hasColumn('sales_return_items', 'titipan')) {
            Schema::table('sales_return_items', function (Blueprint $table): void {
                $table->decimal('titipan', 15, 2)->default(0)->after('unit_price');
            });
        }

        if (Schema::hasTable('sales_orders') && ! Schema::hasColumn('sales_orders', 'total_titipan')) {
            Schema::table('sales_orders', function (Blueprint $table): void {
                $table->decimal('total_titipan', 15, 2)->default(0)->after('subtotal');
            });
        }

        if (Schema::hasTable('sales_invoices') && ! Schema::hasColumn('sales_invoices', 'total_titipan')) {
            Schema::table('sales_invoices', function (Blueprint $table): void {
                $table->decimal('total_titipan', 15, 2)->default(0)->after('subtotal');
            });
        }

        if (Schema::hasTable('sales_returns') && ! Schema::hasColumn('sales_returns', 'total_titipan')) {
            Schema::table('sales_returns', function (Blueprint $table): void {
                $table->decimal('total_titipan', 15, 2)->default(0)->after('subtotal');
            });
        }

        if (Schema::hasTable('items') && ! Schema::hasColumn('items', 'allow_change_price')) {
            Schema::table('items', function (Blueprint $table): void {
                $table->boolean('allow_change_price')->default(false)->after('selling_price');
            });
        }
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        try {
            if (Schema::hasTable('sales_return_items') && Schema::hasColumn('sales_return_items', 'titipan')) {
                Schema::table('sales_return_items', function (Blueprint $table): void {
                    $table->dropColumn('titipan');
                });
            }

            if (Schema::hasTable('sales_invoice_items') && Schema::hasColumn('sales_invoice_items', 'titipan')) {
                Schema::table('sales_invoice_items', function (Blueprint $table): void {
                    $table->dropColumn('titipan');
                });
            }

            if (Schema::hasTable('delivery_order_items') && Schema::hasColumn('delivery_order_items', 'titipan')) {
                Schema::table('delivery_order_items', function (Blueprint $table): void {
                    $table->dropColumn('titipan');
                });
            }

            if (Schema::hasTable('sales_order_items') && Schema::hasColumn('sales_order_items', 'titipan')) {
                Schema::table('sales_order_items', function (Blueprint $table): void {
                    $table->dropColumn('titipan');
                });
            }

            if (Schema::hasTable('sales_returns') && Schema::hasColumn('sales_returns', 'total_titipan')) {
                Schema::table('sales_returns', function (Blueprint $table): void {
                    $table->dropColumn('total_titipan');
                });
            }

            if (Schema::hasTable('sales_invoices') && Schema::hasColumn('sales_invoices', 'total_titipan')) {
                Schema::table('sales_invoices', function (Blueprint $table): void {
                    $table->dropColumn('total_titipan');
                });
            }

            if (Schema::hasTable('sales_orders') && Schema::hasColumn('sales_orders', 'total_titipan')) {
                Schema::table('sales_orders', function (Blueprint $table): void {
                    $table->dropColumn('total_titipan');
                });
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};

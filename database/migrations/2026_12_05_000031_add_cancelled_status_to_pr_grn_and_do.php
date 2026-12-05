<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE purchase_requisitions MODIFY COLUMN status VARCHAR(30) NOT NULL DEFAULT 'draft'");
            DB::statement("ALTER TABLE goods_receipts MODIFY COLUMN status VARCHAR(30) NOT NULL DEFAULT 'draft'");
            DB::statement("ALTER TABLE delivery_orders MODIFY COLUMN status VARCHAR(30) NOT NULL DEFAULT 'draft'");

            return;
        }

        Schema::table('purchase_requisitions', function (Blueprint $table) {
            $table->string('status', 30)->default('draft')->change();
        });
        Schema::table('goods_receipts', function (Blueprint $table) {
            $table->string('status', 30)->default('draft')->change();
        });
        Schema::table('delivery_orders', function (Blueprint $table) {
            $table->string('status', 30)->default('draft')->change();
        });
    }

    public function down(): void
    {
        // Keep VARCHAR(30) to avoid data loss on existing cancelled records
    }
};

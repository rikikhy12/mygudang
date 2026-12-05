<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            Schema::create('settings', function (Blueprint $table) {
                $table->id();
                $table->string('key')->unique();
                $table->text('value')->nullable();
                $table->string('group')->default('company');
                $table->string('type')->default('text');
                $table->string('description')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('audit_logs')) {
            Schema::create('audit_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('user_name')->nullable();
                $table->string('module', 100)->index();
                $table->string('action', 50)->index();
                $table->string('model_type')->nullable();
                $table->unsignedBigInteger('model_id')->nullable();
                $table->string('reference_no')->nullable()->index();
                $table->text('description')->nullable();
                $table->json('old_values')->nullable();
                $table->json('new_values')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->string('computer_name')->nullable();
                $table->text('user_agent')->nullable();
                $table->timestamps();
                $table->index(['model_type', 'model_id']);
                $table->index('created_at');
            });
        }

        if (! Schema::hasTable('print_layouts')) {
            Schema::create('print_layouts', function (Blueprint $table) {
                $table->id();
                $table->string('doc_type', 50)->index();
                $table->string('name', 150);
                $table->string('paper_size', 30)->default('HALF_A4');
                $table->string('orientation', 20)->default('landscape');
                $table->decimal('page_width', 8, 2)->default(210);
                $table->decimal('page_height', 8, 2)->default(148);
                $table->decimal('margin_top', 6, 2)->default(6);
                $table->decimal('margin_right', 6, 2)->default(8);
                $table->decimal('margin_bottom', 6, 2)->default(6);
                $table->decimal('margin_left', 6, 2)->default(8);
                $table->string('font_family', 150)->default('GT Walsheim Pro, Inter, sans-serif');
                $table->longText('elements')->nullable();
                $table->boolean('is_active')->default(false)->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        // Seed default company settings if not already present
        $mainBranch = DB::table('branches')->where('is_main', true)->first() ?: DB::table('branches')->first();
        $defaults = [
            ['key' => 'company_name', 'value' => 'RIZAL STORE - MYGUDANG ERP', 'group' => 'company', 'description' => 'Nama resmi perusahaan pada kop dokumen & sistem'],
            ['key' => 'company_tagline', 'value' => $mainBranch->name ?? 'Supplies Daging & Enterprise Logistics', 'group' => 'company', 'description' => 'Subjudul / bidang usaha perusahaan'],
            ['key' => 'company_address', 'value' => $mainBranch->address ?? 'Cikupa', 'group' => 'company', 'description' => 'Alamat lengkap perusahaan'],
            ['key' => 'company_phone', 'value' => $mainBranch->phone ?? '021-5550100', 'group' => 'company', 'description' => 'Nomor telepon resmi'],
            ['key' => 'company_email', 'value' => $mainBranch->email ?? 'billing@mygudang.com', 'group' => 'company', 'description' => 'Email resmi perusahaan'],
            ['key' => 'company_npwp', 'value' => '', 'group' => 'company', 'description' => 'NPWP perusahaan'],
            ['key' => 'company_bank_info', 'value' => 'Bank BCA 123-456-7890 a/n RIZAL STORE - MYGUDANG ERP', 'group' => 'company', 'description' => 'Info rekening transfer pada catatan faktur'],
            ['key' => 'company_logo', 'value' => 'assets/media/logos/Logosg.png', 'group' => 'company', 'description' => 'Logo perusahaan untuk kop cetakan'],
        ];

        $now = now();
        foreach ($defaults as $row) {
            if (! DB::table('settings')->where('key', $row['key'])->exists()) {
                DB::table('settings')->insert(array_merge($row, [
                    'type' => 'text',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('print_layouts');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('settings');
    }
};

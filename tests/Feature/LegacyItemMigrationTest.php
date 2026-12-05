<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\StockLedger;
use App\Services\LegacyItemMigrationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegacyItemMigrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_legacy_item_migration_command_supports_dry_run_live_run_and_idempotency(): void
    {
        $payload = [
            'brands' => [
                ['KdBrand' => 'B01', 'NamaBrand' => 'Swift Beef'],
                ['KdBrand' => 'B02', 'NamaBrand' => 'JBS Prima'],
            ],
            'items' => [
                [
                    'PCode' => 'LEG-001',
                    'NamaLengkap' => 'Shortplate USA Box',
                    'Satuan' => 'KG',
                    'Barcode' => '8991002001',
                    'KdBrand' => 'B01',
                    'Status' => 'A',
                    'hpp' => 98000,
                    'harga_beli' => 95000,
                    'latest_sales_harga' => 118000,
                    'harga_jual' => 115000,
                    'stock_kg' => 150.5,
                    'stock_koli' => 12,
                ],
                [
                    'PCode' => 'LEG-002',
                    'NamaLengkap' => 'Knuckle Non Aktif',
                    'Satuan' => 'UNKNOWN_UOM',
                    'Barcode' => '8991002001', // collides with LEG-001
                    'KdBrand' => 'B02',
                    'Status' => 'N',
                    'hpp' => 0,
                    'harga_beli' => 82000,
                    'latest_sales_harga' => 0,
                    'harga_jual' => 97000,
                    'stock_kg' => 0,
                    'stock_koli' => 0,
                ],
            ],
        ];

        $tmpFile = storage_path('app/test_legacy_items_migration.json');
        file_put_contents($tmpFile, json_encode($payload, JSON_THROW_ON_ERROR));

        try {
            $initialItemCount = Item::count();

            // 1. Dry-run rolls back everything
            $this->artisan('mygudang:migrate-legacy-items', [
                '--json' => $tmpFile,
                '--dry-run' => true,
            ])->assertExitCode(0);

            $this->assertEquals($initialItemCount, Item::count());
            $this->assertEquals(0, StockLedger::where('reference_type', 'LEGACY_MIGRATION')->count());
            $this->assertNull(Brand::where('code', 'BRD-B01')->first());

            // 2. Live migration creates brands, items, CAT-MEAT, and opening stock ledgers
            $this->artisan('mygudang:migrate-legacy-items', [
                '--json' => $tmpFile,
            ])->assertExitCode(0);

            $this->assertNotNull(ItemCategory::where('code', 'CAT-MEAT')->first());
            $brand1 = Brand::where('code', 'BRD-B01')->firstOrFail();
            $this->assertEquals('Swift Beef', $brand1->name);

            $item1 = Item::where('code', 'LEG-001')->firstOrFail();
            $this->assertEquals('Shortplate USA Box', $item1->name);
            $this->assertEquals('8991002001', $item1->barcode);
            $this->assertTrue((bool) $item1->is_active);
            $this->assertEquals(98000.00, (float) $item1->purchase_price);
            $this->assertEquals(118000.00, (float) $item1->selling_price);
            $this->assertEquals(150.50, (float) $item1->current_stock);
            $this->assertEquals(12.00, (float) $item1->current_koli);
            $this->assertEquals($brand1->id, $item1->brand_id);

            $item2 = Item::where('code', 'LEG-002')->firstOrFail();
            $this->assertNull($item2->barcode, 'Barcode collision must resolve safely to null');
            $this->assertFalse((bool) $item2->is_active);
            $this->assertEquals(82000.00, (float) $item2->purchase_price);
            $this->assertEquals(97000.00, (float) $item2->selling_price);
            $this->assertEquals(1, StockLedger::where('reference_type', 'LEGACY_MIGRATION')->count());

            // 3. Re-running migration is idempotent (no duplicate MIG-GR stock ledger)
            $secondRunSummary = app(LegacyItemMigrationService::class)->migrate($payload['brands'], $payload['items']);
            $this->assertEquals(0, $secondRunSummary['items_created']);
            $this->assertEquals(2, $secondRunSummary['items_updated']);
            $this->assertEquals(0, $secondRunSummary['stock_movements_created']);

            $item1->refresh();
            $this->assertEquals(150.50, (float) $item1->current_stock);
            $this->assertEquals(1, StockLedger::where('reference_type', 'LEGACY_MIGRATION')->where('reference_no', 'MIG-GR-LEG-001')->count());
        } finally {
            @unlink($tmpFile);
        }
    }
}

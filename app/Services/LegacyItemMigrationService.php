<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\ChartOfAccount;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\StockLedger;
use App\Models\Unit;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Throwable;

class LegacyItemMigrationService
{
    public function __construct(private InventoryService $inventoryService) {}

    /**
     * Migrate brands, items, prices, and opening stocks from legacy gudang_rijal payloads.
     *
     * @param  array<int, array<string, mixed>>  $brandsData
     * @param  array<int, array<string, mixed>>  $itemsData
     * @param  array{warehouse_code?: ?string, dry_run?: bool, transaction_date?: string}  $options
     * @return array{
     *     brands_upserted: int,
     *     items_created: int,
     *     items_updated: int,
     *     stock_movements_created: int,
     *     skipped: int,
     *     barcode_collisions: int
     * }
     */
    public function migrate(array $brandsData, array $itemsData, array $options = []): array
    {
        $warehouseCode = isset($options['warehouse_code']) && trim((string) $options['warehouse_code']) !== ''
            ? trim((string) $options['warehouse_code'])
            : null;
        $dryRun = (bool) ($options['dry_run'] ?? false);
        $transactionDate = isset($options['transaction_date']) && trim((string) $options['transaction_date']) !== ''
            ? trim((string) $options['transaction_date'])
            : '2026-09-30';

        $summary = [
            'brands_upserted' => 0,
            'items_created' => 0,
            'items_updated' => 0,
            'stock_movements_created' => 0,
            'skipped' => 0,
            'barcode_collisions' => 0,
        ];

        DB::beginTransaction();

        try {
            $kgUnit = Unit::whereRaw('LOWER(symbol) = ?', ['kg'])->first();
            if (! $kgUnit) {
                $kgUnit = Unit::create([
                    'name' => 'Kilogram',
                    'symbol' => 'KG',
                ]);
            }

            $meatCategory = ItemCategory::firstOrCreate(
                ['code' => 'CAT-MEAT'],
                [
                    'name' => 'Daging & Produk Beku',
                    'type' => 'finished_good',
                    'inventory_account_id' => ChartOfAccount::where('code', '1201')->value('id'),
                    'cogs_account_id' => ChartOfAccount::where('code', '5001')->value('id'),
                    'purchase_account_id' => ChartOfAccount::where('code', '1301')->value('id'),
                    'sales_account_id' => ChartOfAccount::where('code', '4001')->value('id'),
                ]
            );

            if ($warehouseCode !== null) {
                $warehouse = Warehouse::firstOrCreate(
                    ['code' => $warehouseCode],
                    [
                        'name' => $warehouseCode,
                        'is_active' => true,
                    ]
                );
            } else {
                $warehouse = Warehouse::where('is_active', true)->first()
                    ?: Warehouse::first()
                    ?: Warehouse::create([
                        'code' => 'WH-PST',
                        'name' => 'Gudang Utama (Pusat)',
                        'is_active' => true,
                    ]);
            }

            $brandMap = [];
            foreach ($brandsData as $brandRow) {
                $kdBrand = trim((string) ($brandRow['KdBrand'] ?? $brandRow['kd_brand'] ?? ''));
                if ($kdBrand === '') {
                    continue;
                }

                $brandCode = 'BRD-'.$kdBrand;
                $brandName = trim((string) ($brandRow['NamaBrand'] ?? $brandRow['nama_brand'] ?? '')) ?: $brandCode;

                $brand = Brand::updateOrCreate(
                    ['code' => $brandCode],
                    [
                        'name' => $brandName,
                        'is_active' => true,
                    ]
                );

                $brandMap[$brandCode] = $brand->id;
                $summary['brands_upserted']++;
            }

            $unitMap = [];
            foreach (Unit::all() as $unit) {
                $unitMap[strtolower($unit->symbol)] = $unit->id;
            }

            foreach ($itemsData as $itemRow) {
                $pcode = trim((string) ($itemRow['PCode'] ?? $itemRow['pcode'] ?? ''));
                if ($pcode === '') {
                    $summary['skipped']++;

                    continue;
                }

                $name = trim((string) ($itemRow['NamaLengkap'] ?? $itemRow['nama_lengkap'] ?? '')) ?: $pcode;

                $rawBarcode = trim((string) ($itemRow['Barcode'] ?? $itemRow['barcode'] ?? ''));
                $barcode = in_array($rawBarcode, ['', '0', '-'], true) ? null : $rawBarcode;
                if ($barcode !== null && Item::where('barcode', $barcode)->where('code', '!=', $pcode)->exists()) {
                    $barcode = null;
                    $summary['barcode_collisions']++;
                }

                $rawUnit = strtolower(trim((string) ($itemRow['Satuan'] ?? $itemRow['satuan'] ?? '')));
                $unitId = ($rawUnit !== '' && isset($unitMap[$rawUnit])) ? $unitMap[$rawUnit] : $kgUnit->id;

                $kdBrand = trim((string) ($itemRow['KdBrand'] ?? $itemRow['kd_brand'] ?? ''));
                $brandId = null;
                if ($kdBrand !== '') {
                    $brandCode = 'BRD-'.$kdBrand;
                    if (! array_key_exists($brandCode, $brandMap)) {
                        $brandMap[$brandCode] = Brand::where('code', $brandCode)->value('id');
                    }
                    $brandId = $brandMap[$brandCode] ?: null;
                }

                $hpp = (float) ($itemRow['hpp'] ?? $itemRow['HPP'] ?? 0);
                $hargaBeli = (float) ($itemRow['harga_beli'] ?? $itemRow['HargaBeli'] ?? 0);
                $purchasePrice = max(0.0, round($hpp > 0 ? $hpp : $hargaBeli, 2));

                $latestSalesHarga = (float) ($itemRow['latest_sales_harga'] ?? $itemRow['Harga'] ?? 0);
                $hargaJual = (float) ($itemRow['harga_jual'] ?? $itemRow['HargaJual'] ?? 0);
                $sellingPrice = max(0.0, round($latestSalesHarga > 0 ? $latestSalesHarga : $hargaJual, 2));

                $rawStatus = $itemRow['Status'] ?? $itemRow['status'] ?? null;
                $isActive = in_array($rawStatus, ['A', '', null], true);

                $item = Item::where('code', $pcode)->first();
                if ($item) {
                    $item->update([
                        'name' => $name,
                        'barcode' => $barcode,
                        'unit_id' => $unitId,
                        'brand_id' => $brandId,
                        'purchase_price' => $purchasePrice,
                        'selling_price' => $sellingPrice,
                        'is_active' => $isActive,
                    ]);
                    $summary['items_updated']++;
                } else {
                    $item = Item::create([
                        'code' => $pcode,
                        'barcode' => $barcode,
                        'name' => $name,
                        'category_id' => $meatCategory->id,
                        'brand_id' => $brandId,
                        'unit_id' => $unitId,
                        'item_type' => 'finished_good',
                        'purchase_price' => $purchasePrice,
                        'selling_price' => $sellingPrice,
                        'min_stock' => 0,
                        'current_stock' => 0,
                        'current_koli' => 0,
                        'is_active' => $isActive,
                    ]);
                    $summary['items_created']++;
                }

                $stockKg = max(0.0, round((float) ($itemRow['stock_kg'] ?? 0), 2));
                $stockKoli = max(0.0, round((float) ($itemRow['stock_koli'] ?? 0), 2));
                $referenceNo = 'MIG-GR-'.$pcode;

                $ledgerExists = StockLedger::where('reference_type', 'LEGACY_MIGRATION')
                    ->where('reference_no', $referenceNo)
                    ->exists();

                if (! $ledgerExists && ($stockKg > 0 || $stockKoli > 0)) {
                    $this->inventoryService->recordStockMovement(
                        $item->id,
                        $warehouse->id,
                        'LEGACY_MIGRATION',
                        $item->id,
                        $referenceNo,
                        'in',
                        $stockKg,
                        $purchasePrice,
                        'Migrasi Saldo Stok Legacy gudang_rijal (2026-09)',
                        $transactionDate,
                        $stockKoli
                    );
                    $summary['stock_movements_created']++;
                }
            }

            if ($dryRun) {
                DB::rollBack();
            } else {
                DB::commit();
            }
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return $summary;
    }
}

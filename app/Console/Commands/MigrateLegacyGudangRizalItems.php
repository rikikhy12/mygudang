<?php

namespace App\Console\Commands;

use App\Services\LegacyItemMigrationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MigrateLegacyGudangRizalItems extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mygudang:migrate-legacy-items
        {--source-db=gudang_rijal : Source database schema name}
        {--connection= : Laravel database connection name}
        {--json= : Optional path to JSON payload containing brands and items}
        {--warehouse-code= : Target warehouse code for opening stock balances}
        {--dry-run : Simulate migration and roll back all changes}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Migrate legacy brands, items, prices, and 2026-09 opening stocks from gudang_rijal into mygudang';

    /**
     * Execute the console command.
     */
    public function handle(LegacyItemMigrationService $migrationService): int
    {
        $jsonPath = $this->option('json');
        $warehouseCode = $this->option('warehouse-code');
        $dryRun = (bool) $this->option('dry-run');

        if (is_string($jsonPath) && trim($jsonPath) !== '') {
            if (! is_file($jsonPath)) {
                $this->error("JSON file not found: {$jsonPath}");

                return self::FAILURE;
            }

            $decoded = json_decode((string) file_get_contents($jsonPath), true);
            if (! is_array($decoded)) {
                $this->error("Invalid JSON payload in file: {$jsonPath}");

                return self::FAILURE;
            }

            $brandsData = is_array($decoded['brands'] ?? null) ? $decoded['brands'] : [];
            $itemsData = is_array($decoded['items'] ?? null) ? $decoded['items'] : [];
        } else {
            $sourceDb = (string) ($this->option('source-db') ?: 'gudang_rijal');
            if (preg_match('/^[A-Za-z0-9_]+$/', $sourceDb) !== 1) {
                $this->error("Invalid source database name: {$sourceDb}");

                return self::FAILURE;
            }

            $connectionName = $this->option('connection') ?: config('database.default');
            $db = DB::connection((string) $connectionName);

            $brandRows = $db->select("SELECT KdBrand, NamaBrand FROM `{$sourceDb}`.`brand` ORDER BY KdBrand");
            $itemRows = $db->select("
                SELECT
                    m.PCode,
                    m.NamaLengkap,
                    m.Satuan,
                    m.Barcode,
                    m.KdBrand,
                    m.Status,
                    COALESCE(st.stock_kg, 0) AS stock_kg,
                    COALESCE(st.stock_koli, 0) AS stock_koli,
                    COALESCE(h.hpp, 0) AS hpp,
                    COALESCE(h.harga_beli, 0) AS harga_beli,
                    COALESCE(h.harga_jual, 0) AS harga_jual,
                    COALESCE(sd.latest_harga, 0) AS latest_sales_harga
                FROM `{$sourceDb}`.`masterbarang` m
                LEFT JOIN (
                    SELECT PCode, SUM(GAkhir09) AS stock_kg, SUM(GAkhirB09) AS stock_koli
                    FROM `{$sourceDb}`.`stock`
                    WHERE Tahun = '2026' AND Status = 'G'
                    GROUP BY PCode
                ) st ON st.PCode = m.PCode
                LEFT JOIN (
                    SELECT PCode, MAX(HPP) AS hpp, MAX(HargaBeli) AS harga_beli, MAX(HargaJual) AS harga_jual
                    FROM `{$sourceDb}`.`hpp`
                    GROUP BY PCode
                ) h ON h.PCode = m.PCode
                LEFT JOIN (
                    SELECT sd1.PCode, MAX(sd1.Harga) AS latest_harga
                    FROM `{$sourceDb}`.`sales_detail` sd1
                    INNER JOIN (
                        SELECT PCode, MAX(Sid) AS max_sid
                        FROM `{$sourceDb}`.`sales_detail`
                        WHERE Harga > 0
                        GROUP BY PCode
                    ) sd_max ON sd1.PCode = sd_max.PCode AND sd1.Sid = sd_max.max_sid
                    GROUP BY sd1.PCode
                ) sd ON sd.PCode = m.PCode
                ORDER BY m.PCode
            ");

            $brandsData = array_map(static fn (object $row): array => (array) $row, $brandRows);
            $itemsData = array_map(static fn (object $row): array => (array) $row, $itemRows);
        }

        $summary = $migrationService->migrate($brandsData, $itemsData, [
            'warehouse_code' => is_string($warehouseCode) ? $warehouseCode : null,
            'dry_run' => $dryRun,
        ]);

        $mode = $dryRun ? 'DRY-RUN' : 'LIVE';
        $this->info("[{$mode}] Legacy item migration completed:");
        foreach ($summary as $key => $value) {
            $this->line(" - {$key}: {$value}");
        }

        return self::SUCCESS;
    }
}

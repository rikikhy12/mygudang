<?php

namespace App\Console\Commands;

use App\Services\LegacyContactMigrationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MigrateLegacyGudangRizalContacts extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mygudang:migrate-legacy-contacts
        {--source-db=gudang_rijal : Source database schema name}
        {--connection= : Laravel database connection name}
        {--json= : Optional path to JSON payload containing customers and suppliers}
        {--dry-run : Simulate migration and roll back all changes}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Migrate legacy customers and suppliers from gudang_rijal into mygudang contacts';

    /**
     * Execute the console command.
     */
    public function handle(LegacyContactMigrationService $migrationService): int
    {
        $jsonPath = $this->option('json');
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

            $customersData = is_array($decoded['customers'] ?? null) ? $decoded['customers'] : [];
            $suppliersData = is_array($decoded['suppliers'] ?? null) ? $decoded['suppliers'] : [];
        } else {
            $sourceDb = (string) ($this->option('source-db') ?: 'gudang_rijal');
            if (preg_match('/^[A-Za-z0-9_]+$/', $sourceDb) !== 1) {
                $this->error("Invalid source database name: {$sourceDb}");

                return self::FAILURE;
            }

            $connectionName = $this->option('connection') ?: config('database.default');
            $db = DB::connection((string) $connectionName);

            $customerRows = $db->select("
                SELECT KdCustomer, Nama, Contact, Alamat, Kota, Telepon, TelpKirim, NPWP, StatAktif
                FROM `{$sourceDb}`.`customer`
                ORDER BY KdCustomer
            ");

            $supplierRows = $db->select("
                SELECT KdSupplier, Nama, Contact, Alamat, Kota, Telepon, TelpKirim, NPWP, StatAktif
                FROM `{$sourceDb}`.`supplier`
                ORDER BY KdSupplier
            ");

            $customersData = array_map(static fn (object $row): array => (array) $row, $customerRows);
            $suppliersData = array_map(static fn (object $row): array => (array) $row, $supplierRows);
        }

        $summary = $migrationService->migrate($customersData, $suppliersData, [
            'dry_run' => $dryRun,
        ]);

        $modeLabel = $dryRun ? '[DRY-RUN]' : '[LIVE]';
        $this->info("{$modeLabel} Legacy contact migration completed:");
        foreach ($summary as $key => $value) {
            $this->line(" - {$key}: {$value}");
        }

        return self::SUCCESS;
    }
}

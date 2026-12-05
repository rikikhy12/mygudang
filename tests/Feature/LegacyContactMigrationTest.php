<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Services\LegacyContactMigrationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegacyContactMigrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_legacy_contact_migration_supports_dry_run_live_run_and_idempotency(): void
    {
        $payload = [
            'customers' => [
                [
                    'KdCustomer' => 'UY0001',
                    'Nama' => 'UY Daging',
                    'Alamat' => 'Pasar Kemis',
                    'Kota' => 'Tangerang',
                    'Telepon' => '08123456789',
                    'NPWP' => '0',
                    'StatAktif' => '0',
                ],
                [
                    'KdCustomer' => 'IK0001',
                    'Nama' => 'IKOK',
                    'Alamat' => '',
                    'Kota' => 'Cikupa',
                    'Telepon' => '0',
                    'NPWP' => '-',
                    'StatAktif' => null,
                ],
            ],
            'suppliers' => [
                [
                    'KdSupplier' => 'CV0023',
                    'Nama' => 'CV PRIMA JAYA MANDIRI',
                    'Alamat' => 'Jl. Raya Serang KM 12',
                    'Kota' => 'Tangerang',
                    'Telepon' => '021-5551234',
                    'NPWP' => '01.234.567.8-415.000',
                    'StatAktif' => '0',
                ],
            ],
        ];

        $tmpFile = storage_path('app/test_legacy_contacts_migration.json');
        file_put_contents($tmpFile, json_encode($payload, JSON_THROW_ON_ERROR));

        try {
            $initialCount = Contact::count();

            // 1. Dry-run rolls back everything
            $this->artisan('mygudang:migrate-legacy-contacts', [
                '--json' => $tmpFile,
                '--dry-run' => true,
            ])->assertExitCode(0);

            $this->assertEquals($initialCount, Contact::count());
            $this->assertNull(Contact::where('code', 'CUST-UY0001')->first());

            // 2. Live run creates customers and suppliers cleanly
            $this->artisan('mygudang:migrate-legacy-contacts', [
                '--json' => $tmpFile,
            ])->assertExitCode(0);

            $cust1 = Contact::where('code', 'CUST-UY0001')->firstOrFail();
            $this->assertEquals('customer', $cust1->type);
            $this->assertEquals('UY Daging', $cust1->name);
            $this->assertEquals('Pasar Kemis, Tangerang', $cust1->address);
            $this->assertEquals('08123456789', $cust1->phone);
            $this->assertNull($cust1->tax_number);
            $this->assertTrue((bool) $cust1->is_active);

            $cust2 = Contact::where('code', 'CUST-IK0001')->firstOrFail();
            $this->assertEquals('Cikupa', $cust2->address);
            $this->assertNull($cust2->phone);
            $this->assertTrue((bool) $cust2->is_active);

            $supp1 = Contact::where('code', 'SUP-CV0023')->firstOrFail();
            $this->assertEquals('supplier', $supp1->type);
            $this->assertEquals('CV PRIMA JAYA MANDIRI', $supp1->name);
            $this->assertEquals('01.234.567.8-415.000', $supp1->tax_number);

            // 3. Re-running migration is idempotent
            $secondRun = app(LegacyContactMigrationService::class)->migrate($payload['customers'], $payload['suppliers']);
            $this->assertEquals(0, $secondRun['customers_created']);
            $this->assertEquals(2, $secondRun['customers_updated']);
            $this->assertEquals(0, $secondRun['suppliers_created']);
            $this->assertEquals(1, $secondRun['suppliers_updated']);
        } finally {
            @unlink($tmpFile);
        }
    }
}

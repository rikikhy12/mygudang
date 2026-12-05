<?php

namespace App\Services;

use App\Models\Contact;
use Illuminate\Support\Facades\DB;
use Throwable;

class LegacyContactMigrationService
{
    /**
     * Migrate customers and suppliers from legacy gudang_rijal payloads into contacts.
     *
     * @param  array<int, array<string, mixed>>  $customersData
     * @param  array<int, array<string, mixed>>  $suppliersData
     * @param  array{dry_run?: bool}  $options
     * @return array{
     *     customers_created: int,
     *     customers_updated: int,
     *     suppliers_created: int,
     *     suppliers_updated: int,
     *     skipped: int
     * }
     */
    public function migrate(array $customersData, array $suppliersData, array $options = []): array
    {
        $dryRun = (bool) ($options['dry_run'] ?? false);

        $summary = [
            'customers_created' => 0,
            'customers_updated' => 0,
            'suppliers_created' => 0,
            'suppliers_updated' => 0,
            'skipped' => 0,
        ];

        DB::beginTransaction();

        try {
            foreach ($customersData as $row) {
                $legacyCode = trim((string) ($row['KdCustomer'] ?? $row['kd_customer'] ?? ''));
                if ($legacyCode === '') {
                    $summary['skipped']++;

                    continue;
                }

                $code = 'CUST-'.$legacyCode;
                $payload = $this->buildContactPayload($row, $legacyCode, 'customer');

                $existing = Contact::where('code', $code)->first();
                if ($existing) {
                    $existing->update($payload);
                    $summary['customers_updated']++;
                } else {
                    Contact::create(array_merge(['code' => $code], $payload));
                    $summary['customers_created']++;
                }
            }

            foreach ($suppliersData as $row) {
                $legacyCode = trim((string) ($row['KdSupplier'] ?? $row['kd_supplier'] ?? ''));
                if ($legacyCode === '') {
                    $summary['skipped']++;

                    continue;
                }

                $code = 'SUP-'.$legacyCode;
                $payload = $this->buildContactPayload($row, $legacyCode, 'supplier');

                $existing = Contact::where('code', $code)->first();
                if ($existing) {
                    $existing->update($payload);
                    $summary['suppliers_updated']++;
                } else {
                    Contact::create(array_merge(['code' => $code], $payload));
                    $summary['suppliers_created']++;
                }
            }

            if ($dryRun) {
                DB::rollBack();
            } else {
                DB::commit();
            }

            return $summary;
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }
    }

    /**
     * Build normalized contact attributes from a legacy customer/supplier row.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function buildContactPayload(array $row, string $fallbackName, string $type): array
    {
        $name = $this->cleanText($row['Nama'] ?? $row['nama'] ?? null) ?? $fallbackName;

        $address = $this->cleanText($row['Alamat'] ?? $row['alamat'] ?? null);
        $city = $this->cleanText($row['Kota'] ?? $row['kota'] ?? null);
        $fullAddress = null;
        if ($address !== null && $city !== null && stripos($address, $city) === false) {
            $fullAddress = $address.', '.$city;
        } else {
            $fullAddress = $address ?? $city;
        }

        $phone = $this->cleanText($row['Telepon'] ?? $row['telepon'] ?? null)
            ?? $this->cleanText($row['TelpKirim'] ?? $row['telp_kirim'] ?? null);

        $taxNumber = $this->cleanText($row['NPWP'] ?? $row['npwp'] ?? null);

        $rawStatus = strtoupper(trim((string) ($row['StatAktif'] ?? $row['stat_aktif'] ?? '')));
        $isActive = ! in_array($rawStatus, ['N', 'T', 'I'], true);

        return [
            'type' => $type,
            'name' => $name,
            'phone' => $phone,
            'address' => $fullAddress,
            'tax_number' => $taxNumber,
            'is_active' => $isActive,
        ];
    }

    private function cleanText(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);
        if (in_array($trimmed, ['', '0', '-'], true)) {
            return null;
        }

        return $trimmed;
    }
}

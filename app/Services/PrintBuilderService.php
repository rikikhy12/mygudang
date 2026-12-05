<?php

namespace App\Services;

use App\Helpers\NumberHelper;
use App\Models\CashTransaction;
use App\Models\DeliveryOrder;
use App\Models\GoodsReceipt;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseOrder;
use App\Models\SalesInvoice;
use App\Models\SalesOrder;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class PrintBuilderService
{
    protected const HIDDEN_COLUMNS = ['password', 'remember_token', 'created_at', 'updated_at'];

    public const DOCS = [
        'sales_invoice' => [
            'label' => 'Faktur Penjualan (AR)',
            'model' => SalesInvoice::class,
            'table' => 'sales_invoices',
            'items_relation' => 'items',
            'items_table' => 'sales_invoice_items',
            'relations' => ['customer', 'salesOrder', 'deliveryOrder', 'creator'],
            'item_relations' => ['item', 'item.unit'],
            'doc_no' => 'invoice_number',
            'default_paper' => 'HALF_A4',
            'default_w' => 210,
            'default_h' => 148,
        ],
        'purchase_invoice' => [
            'label' => 'Faktur Pembelian (AP)',
            'model' => PurchaseInvoice::class,
            'table' => 'purchase_invoices',
            'items_relation' => 'items',
            'items_table' => 'purchase_invoice_items',
            'relations' => ['supplier', 'purchaseOrder', 'goodsReceipt', 'warehouse', 'creator'],
            'item_relations' => ['item', 'item.unit'],
            'doc_no' => 'invoice_number',
            'default_paper' => 'HALF_A4',
            'default_w' => 210,
            'default_h' => 148,
        ],
        'sales_order' => [
            'label' => 'Sales Order (SO)',
            'model' => SalesOrder::class,
            'table' => 'sales_orders',
            'items_relation' => 'items',
            'items_table' => 'sales_order_items',
            'relations' => ['customer', 'creator'],
            'item_relations' => ['item', 'item.unit'],
            'doc_no' => 'so_number',
            'default_paper' => 'HALF_A4',
            'default_w' => 210,
            'default_h' => 148,
        ],
        'delivery_order' => [
            'label' => 'Surat Jalan (DO)',
            'model' => DeliveryOrder::class,
            'table' => 'delivery_orders',
            'items_relation' => 'items',
            'items_table' => 'delivery_order_items',
            'relations' => ['customer', 'salesOrder', 'warehouse', 'creator'],
            'item_relations' => ['item', 'item.unit'],
            'doc_no' => 'do_number',
            'default_paper' => 'HALF_A4',
            'default_w' => 210,
            'default_h' => 148,
        ],
        'purchase_order' => [
            'label' => 'Purchase Order (PO)',
            'model' => PurchaseOrder::class,
            'table' => 'purchase_orders',
            'items_relation' => 'items',
            'items_table' => 'purchase_order_items',
            'relations' => ['supplier', 'creator'],
            'item_relations' => ['item', 'item.unit'],
            'doc_no' => 'po_number',
            'default_paper' => 'HALF_A4',
            'default_w' => 210,
            'default_h' => 148,
        ],
        'goods_receipt' => [
            'label' => 'Penerimaan Barang (GRN)',
            'model' => GoodsReceipt::class,
            'table' => 'goods_receipts',
            'items_relation' => 'items',
            'items_table' => 'goods_receipt_items',
            'relations' => ['supplier', 'purchaseOrder', 'warehouse', 'creator'],
            'item_relations' => ['item', 'item.unit'],
            'doc_no' => 'grn_number',
            'default_paper' => 'HALF_A4',
            'default_w' => 210,
            'default_h' => 148,
        ],
        'cash_voucher' => [
            'label' => 'Voucher Kas Masuk / Keluar',
            'model' => CashTransaction::class,
            'table' => 'cash_transactions',
            'items_relation' => 'items',
            'items_table' => 'cash_transaction_items',
            'relations' => ['account', 'targetAccount', 'contact', 'creator'],
            'item_relations' => ['account'],
            'doc_no' => 'transaction_number',
            'default_paper' => 'THIRD_A4',
            'default_w' => 210,
            'default_h' => 98,
        ],
    ];

    public const FONTS = [
        'GT Walsheim Pro, Inter, sans-serif' => 'GT Walsheim Pro (Default)',
        'Inter, Arial, sans-serif' => 'Inter / Clean Sans',
        'Arial, Helvetica, sans-serif' => 'Arial / Helvetica',
        'Verdana, Geneva, sans-serif' => 'Verdana (Tajam di Dot Matrix)',
        'Courier New, monospace' => 'Courier New (Dot Matrix)',
        'Georgia, serif' => 'Georgia (Formal Serif)',
    ];

    public static function isModuleLinked(string $docType): bool
    {
        return (string) Setting::get("print_builder_linked_{$docType}", '0') === '1';
    }

    public static function setModuleLinked(string $docType, bool $linked): void
    {
        Setting::set("print_builder_linked_{$docType}", $linked ? '1' : '0', 'print_builder', "Aktifkan Print Builder untuk {$docType}");
    }

    /**
     * Describe the database tables & relations bound to a docType.
     *
     * @return array{table: string, items_table: string, relations: array<int, string>, item_fields: array<string, string>}
     */
    public function schemaMetadata(string $docType): array
    {
        $cfg = self::DOCS[$docType] ?? self::DOCS['sales_invoice'];
        $itemFields = ['no' => 'Nomor Urut Baris'];

        if (Schema::hasTable($cfg['items_table'])) {
            foreach (Schema::getColumnListing($cfg['items_table']) as $col) {
                if (in_array($col, self::HIDDEN_COLUMNS, true)) {
                    continue;
                }
                $itemFields[$col] = "{$cfg['items_table']}.{$col}";
            }
        }

        if ($docType === 'cash_voucher') {
            $itemFields['account_name'] = 'Akun Lawan (Kode - Nama)';
            $itemFields['account.code'] = 'chart_of_accounts.code';
            $itemFields['account.name'] = 'chart_of_accounts.name';
        } else {
            $itemFields['item_code'] = 'Kode / SKU Barang';
            $itemFields['item_name'] = 'Nama Barang';
            $itemFields['qty'] = 'Qty Terformat';
            $itemFields['item.code'] = 'items.code';
            $itemFields['item.name'] = 'items.name';
            $itemFields['item.barcode'] = 'items.barcode';
            $itemFields['unit.symbol'] = 'units.symbol';
        }

        return [
            'table' => $cfg['table'],
            'items_table' => $cfg['items_table'],
            'relations' => $cfg['relations'],
            'item_fields' => $itemFields,
        ];
    }

    /**
     * Build dynamic field catalog directly from database table schema + relations.
     *
     * @return array<string, array<string, string>>
     */
    public function variableCatalog(string $docType = 'sales_invoice'): array
    {
        $cfg = self::DOCS[$docType] ?? self::DOCS['sales_invoice'];
        $catalog = [
            'Perusahaan (settings)' => [
                '{{company.name}}' => 'Nama Perusahaan',
                '{{company.tagline}}' => 'Tagline Usaha',
                '{{company.address}}' => 'Alamat Perusahaan',
                '{{company.phone}}' => 'Telepon Perusahaan',
                '{{company.email}}' => 'Email Perusahaan',
                '{{company.npwp}}' => 'NPWP Perusahaan',
                '{{company.bank_info}}' => 'Info Rekening Bank',
                '{{company.logo_url}}' => 'URL Logo Perusahaan',
            ],
            'Ringkasan Dokumen (Shortcut)' => [
                '{{doc.number}}' => 'Nomor Dokumen',
                '{{doc.date}}' => 'Tanggal Dokumen',
                '{{doc.due_date}}' => 'Jatuh Tempo',
                '{{doc.status}}' => 'Status Dokumen',
                '{{doc.subtotal}}' => 'Subtotal (Terformat)',
                '{{doc.total_titipan}}' => 'Total Titipan (Terformat)',
                '{{doc.tax_amount}}' => 'PPN (Terformat)',
                '{{doc.grand_total}}' => 'Grand Total (Terformat)',
                '{{doc.terbilang}}' => 'Terbilang Rupiah',
                '{{doc.notes}}' => 'Catatan / Keterangan',
                '{{doc.creator}}' => 'Dibuat Oleh',
                '{{partner.code}}' => 'Kode Pelanggan/Supplier',
                '{{partner.name}}' => 'Nama Pelanggan/Supplier',
                '{{partner.address}}' => 'Alamat Rekanan',
                '{{partner.phone}}' => 'Telepon Rekanan',
            ],
        ];

        // Live columns from main header DB table
        $headerCols = [];
        if (Schema::hasTable($cfg['table'])) {
            foreach (Schema::getColumnListing($cfg['table']) as $col) {
                if (in_array($col, self::HIDDEN_COLUMNS, true)) {
                    continue;
                }
                $headerCols["{{{$cfg['table']}.{$col}}}"] = "{$cfg['table']}.{$col}";
            }
        }
        if ($headerCols !== []) {
            $catalog["Tabel Header ({$cfg['table']})"] = $headerCols;
        }

        // Live columns from related tables (contacts, warehouses, accounts, etc.)
        $modelInstance = new ($cfg['model'])();
        foreach ($cfg['relations'] as $relName) {
            if (! method_exists($modelInstance, $relName)) {
                continue;
            }
            try {
                $relTable = $modelInstance->{$relName}()->getRelated()->getTable();
                if (! Schema::hasTable($relTable)) {
                    continue;
                }
                $relCols = [];
                foreach (Schema::getColumnListing($relTable) as $col) {
                    if (in_array($col, self::HIDDEN_COLUMNS, true)) {
                        continue;
                    }
                    $relCols["{{{$relName}.{$col}}}"] = "{$relTable}.{$col}";
                }
                if ($relCols !== []) {
                    $catalog["Relasi {$relName} ({$relTable})"] = $relCols;
                }
            } catch (\Throwable) {
                // Skip non-standard relation
            }
        }

        return $catalog;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultLayoutAttributes(string $docType, bool $blank = false): array
    {
        $cfg = self::DOCS[$docType] ?? self::DOCS['sales_invoice'];
        $w = (float) $cfg['default_w'];
        $h = (float) $cfg['default_h'];

        return [
            'doc_type' => $docType,
            'name' => $blank ? 'Desain Kosong '.$cfg['label'] : 'Desain Standar '.$cfg['label'],
            'paper_size' => $cfg['default_paper'],
            'orientation' => $w >= $h ? 'landscape' : 'portrait',
            'page_width' => $w,
            'page_height' => $h,
            'margin_top' => 5,
            'margin_right' => 7,
            'margin_bottom' => 5,
            'margin_left' => 7,
            'font_family' => 'GT Walsheim Pro, Inter, sans-serif',
            'elements' => $blank ? [] : $this->defaultElements($docType),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function defaultElements(string $docType): array
    {
        $isCash = $docType === 'cash_voucher';
        $title = strtoupper(self::DOCS[$docType]['label'] ?? 'DOKUMEN');

        $tableCols = match ($docType) {
            'sales_invoice', 'sales_order' => [
                ['label' => 'No', 'field' => 'no', 'align' => 'center', 'width' => '6%'],
                ['label' => 'Barang', 'field' => 'item_name', 'align' => 'left', 'width' => '32%'],
                ['label' => 'Qty', 'field' => 'qty', 'align' => 'right', 'width' => '10%'],
                ['label' => 'Koli', 'field' => 'koli', 'align' => 'center', 'width' => '10%'],
                ['label' => 'Harga', 'field' => 'unit_price', 'align' => 'right', 'width' => '14%'],
                ['label' => 'Titipan', 'field' => 'titipan', 'align' => 'right', 'width' => '12%'],
                ['label' => 'Subtotal', 'field' => 'subtotal', 'align' => 'right', 'width' => '16%'],
            ],
            'cash_voucher' => [
                ['label' => 'No', 'field' => 'no', 'align' => 'center', 'width' => '8%'],
                ['label' => 'Akun Lawan', 'field' => 'account_name', 'align' => 'left', 'width' => '34%'],
                ['label' => 'Uraian', 'field' => 'notes', 'align' => 'left', 'width' => '38%'],
                ['label' => 'Nominal', 'field' => 'amount', 'align' => 'right', 'width' => '20%'],
            ],
            default => [
                ['label' => 'No', 'field' => 'no', 'align' => 'center', 'width' => '6%'],
                ['label' => 'Kode', 'field' => 'item_code', 'align' => 'left', 'width' => '16%'],
                ['label' => 'Nama Barang', 'field' => 'item_name', 'align' => 'left', 'width' => '34%'],
                ['label' => 'Qty', 'field' => 'qty', 'align' => 'right', 'width' => '12%'],
                ['label' => 'Koli', 'field' => 'koli', 'align' => 'center', 'width' => '10%'],
                ['label' => 'Subtotal', 'field' => 'subtotal', 'align' => 'right', 'width' => '22%'],
            ],
        };

        return [
            ['id' => 'el_logo', 'type' => 'image', 'x' => 0, 'y' => 0, 'w' => 14, 'h' => 14, 'src' => '{{company.logo_url}}'],
            ['id' => 'el_comp', 'type' => 'text', 'x' => 16, 'y' => 0, 'w' => 95, 'h' => 7, 'content' => '{{company.name}}', 'fontSize' => 13, 'fontWeight' => 'bold', 'align' => 'left', 'color' => '#0f172a'],
            ['id' => 'el_addr', 'type' => 'text', 'x' => 16, 'y' => 7, 'w' => 95, 'h' => 7, 'content' => '{{company.address}} | Telp: {{company.phone}}', 'fontSize' => 8.5, 'fontWeight' => 'normal', 'align' => 'left', 'color' => '#475569'],
            ['id' => 'el_title', 'type' => 'text', 'x' => 114, 'y' => 0, 'w' => 82, 'h' => 7, 'content' => $title, 'fontSize' => 12, 'fontWeight' => 'bold', 'align' => 'right', 'color' => '#1e3a8a'],
            ['id' => 'el_docno', 'type' => 'text', 'x' => 114, 'y' => 7, 'w' => 82, 'h' => 6, 'content' => 'No: {{doc.number}} | Tgl: {{doc.date}}', 'fontSize' => 9, 'fontWeight' => 'bold', 'align' => 'right', 'color' => '#0f172a'],
            ['id' => 'el_line1', 'type' => 'line', 'x' => 0, 'y' => 16, 'w' => 196, 'h' => 1, 'color' => '#0f172a'],
            ['id' => 'el_partner', 'type' => 'text', 'x' => 0, 'y' => 19, 'w' => 115, 'h' => 9, 'content' => 'Kepada / Rekanan: {{partner.name}} ({{partner.address}})', 'fontSize' => 9.5, 'fontWeight' => 'bold', 'align' => 'left', 'color' => '#0f172a'],
            ['id' => 'el_status', 'type' => 'text', 'x' => 120, 'y' => 19, 'w' => 76, 'h' => 9, 'content' => 'Status: {{doc.status}} | Tempo: {{doc.due_date}}', 'fontSize' => 9, 'fontWeight' => 'normal', 'align' => 'right', 'color' => '#334155'],
            ['id' => 'el_table', 'type' => 'table', 'x' => 0, 'y' => 30, 'w' => 196, 'h' => $isCash ? 28 : 54, 'fontSize' => 9, 'columns' => $tableCols],
            ['id' => 'el_terbilang', 'type' => 'text', 'x' => 0, 'y' => $isCash ? 62 : 88, 'w' => 125, 'h' => 10, 'content' => 'Terbilang: # {{doc.terbilang}} Rupiah #', 'fontSize' => 8.5, 'fontWeight' => 'normal', 'align' => 'left', 'color' => '#1e3a8a'],
            ['id' => 'el_total', 'type' => 'text', 'x' => 128, 'y' => $isCash ? 62 : 88, 'w' => 68, 'h' => 10, 'content' => 'TOTAL: Rp {{doc.grand_total}}', 'fontSize' => 11.5, 'fontWeight' => 'bold', 'align' => 'right', 'color' => '#0f172a'],
            ['id' => 'el_sig1', 'type' => 'text', 'x' => 0, 'y' => $isCash ? 75 : 108, 'w' => 60, 'h' => 14, 'content' => "Diterima Oleh,\n\n( {{partner.name}} )", 'fontSize' => 8.5, 'fontWeight' => 'normal', 'align' => 'center', 'color' => '#334155'],
            ['id' => 'el_sig2', 'type' => 'text', 'x' => 68, 'y' => $isCash ? 75 : 108, 'w' => 60, 'h' => 14, 'content' => "Dibuat Oleh,\n\n( {{doc.creator}} )", 'fontSize' => 8.5, 'fontWeight' => 'normal', 'align' => 'center', 'color' => '#334155'],
            ['id' => 'el_sig3', 'type' => 'text', 'x' => 136, 'y' => $isCash ? 75 : 108, 'w' => 60, 'h' => 14, 'content' => "Disetujui Oleh,\n\n( Supervisor )", 'fontSize' => 8.5, 'fontWeight' => 'normal', 'align' => 'center', 'color' => '#334155'],
        ];
    }

    public function findRecord(string $docType, int|string $id): Model
    {
        $cfg = self::DOCS[$docType] ?? self::DOCS['sales_invoice'];

        return $cfg['model']::findOrFail($id);
    }

    /**
     * @return array<int, array{id: int, label: string}>
     */
    public function sampleRecords(string $docType): array
    {
        $cfg = self::DOCS[$docType] ?? self::DOCS['sales_invoice'];
        $docNoCol = $cfg['doc_no'];

        return $cfg['model']::latest('id')->limit(15)->get()->map(fn ($r) => [
            'id' => $r->id,
            'label' => (string) ($r->{$docNoCol} ?? '#'.$r->id),
        ])->all();
    }

    /**
     * Build flattened context (company + doc shortcuts + live DB header & relation columns) and line rows.
     *
     * @return array{0: array<string, string>, 1: array<int, array<string, string>>}
     */
    public function buildContext(string $docType, ?Model $record): array
    {
        $cfg = self::DOCS[$docType] ?? self::DOCS['sales_invoice'];
        $logoPath = (string) Setting::get('company_logo', 'assets/media/logos/Logosg.png');

        $ctx = [
            'company.name' => (string) Setting::get('company_name', 'RIZAL STORE - MYGUDANG ERP'),
            'company.tagline' => (string) Setting::get('company_tagline', 'Supplies Daging & Enterprise Logistics'),
            'company.address' => (string) Setting::get('company_address', 'Cikupa'),
            'company.phone' => (string) Setting::get('company_phone', '021-5550100'),
            'company.email' => (string) Setting::get('company_email', 'billing@mygudang.com'),
            'company.npwp' => (string) Setting::get('company_npwp', ''),
            'company.bank_info' => (string) Setting::get('company_bank_info', ''),
            'company.logo_url' => asset($logoPath),
            'doc.number' => 'SAMPLE-0001',
            'doc.date' => date('d/m/Y'),
            'doc.due_date' => date('d/m/Y', strtotime('+14 days')),
            'doc.status' => 'POSTED',
            'doc.notes' => '-',
            'doc.subtotal' => '0',
            'doc.total_titipan' => '0',
            'doc.tax_amount' => '0',
            'doc.grand_total' => '0',
            'doc.terbilang' => 'Nol',
            'doc.creator' => auth()->user()?->name ?? 'Admin',
            'partner.code' => '-',
            'partner.name' => '-',
            'partner.address' => '-',
            'partner.phone' => '-',
        ];

        $rows = [];
        if (! $record) {
            return [$ctx, $rows];
        }

        // Eager-load configured relations safely
        $validRels = array_filter($cfg['relations'], fn ($r) => method_exists($record, $r));
        $itemRels = array_map(fn ($r) => $cfg['items_relation'].'.'.$r, $cfg['item_relations']);
        $record->loadMissing(array_merge($validRels, [$cfg['items_relation']], $itemRels));

        // 1. Export ALL raw header table columns: {{table.col}}
        foreach ($record->getAttributes() as $col => $val) {
            if (in_array($col, self::HIDDEN_COLUMNS, true)) {
                continue;
            }
            $ctx["{$cfg['table']}.{$col}"] = $this->formatScalar($col, $val);
        }

        // 2. Export ALL related table columns: {{relation.col}}
        foreach ($validRels as $relName) {
            $relObj = $record->{$relName};
            if ($relObj instanceof Model) {
                foreach ($relObj->getAttributes() as $col => $val) {
                    if (in_array($col, self::HIDDEN_COLUMNS, true)) {
                        continue;
                    }
                    $ctx["{$relName}.{$col}"] = $this->formatScalar($col, $val);
                }
            }
        }

        // 3. Populate friendly doc.* & partner.* shortcuts
        $partner = $record->customer ?? $record->supplier ?? $record->contact ?? null;
        $ctx['doc.number'] = (string) ($record->{$cfg['doc_no']} ?? '#'.$record->id);
        $rawDate = $record->invoice_date ?? $record->order_date ?? $record->delivery_date ?? $record->receipt_date ?? $record->transaction_date ?? null;
        $ctx['doc.date'] = $rawDate ? Carbon::parse($rawDate)->format('d/m/Y') : '-';
        $ctx['doc.due_date'] = ! empty($record->due_date) ? Carbon::parse($record->due_date)->format('d/m/Y') : '-';
        $ctx['doc.status'] = strtoupper((string) ($record->status ?? 'POSTED'));
        $ctx['doc.notes'] = (string) ($record->notes ?? $record->description ?? $ctx['company.bank_info'] ?: '-');
        $ctx['doc.subtotal'] = number_format((float) ($record->subtotal ?? 0), 0, ',', '.');
        $ctx['doc.total_titipan'] = number_format((float) ($record->total_titipan ?? 0), 0, ',', '.');
        $ctx['doc.tax_amount'] = number_format((float) ($record->tax_amount ?? 0), 0, ',', '.');
        $grand = (float) ($record->grand_total ?? $record->total_amount ?? 0);
        $ctx['doc.grand_total'] = number_format($grand, 0, ',', '.');
        $ctx['doc.terbilang'] = NumberHelper::terbilang($grand);
        $ctx['doc.creator'] = $record->creator?->name ?? $record->createdBy?->name ?? 'Admin';
        $ctx['partner.code'] = $partner?->code ?? '-';
        $ctx['partner.name'] = $partner?->name ?? '-';
        $ctx['partner.address'] = $partner?->address ?? '-';
        $ctx['partner.phone'] = $partner?->phone ?? '-';

        // 4. Build line item rows with BOTH raw DB columns and formatted aliases
        $items = $record->{$cfg['items_relation']} ?? collect();
        if ($record instanceof CashTransaction && $items->isEmpty()) {
            $rows[] = [
                'no' => '1',
                'account_name' => ($record->targetAccount?->code ?? '').' - '.($record->targetAccount?->name ?? 'Transfer Kas/Bank'),
                'account.code' => $record->targetAccount?->code ?? '-',
                'account.name' => $record->targetAccount?->name ?? 'Transfer Kas/Bank',
                'notes' => (string) ($record->description ?: 'Transfer internal'),
                'amount' => number_format($grand, 0, ',', '.'),
            ];
        } else {
            $computedTotal = 0.0;
            foreach ($items as $idx => $it) {
                $row = ['no' => (string) ($idx + 1)];
                foreach ($it->getAttributes() as $col => $val) {
                    if (in_array($col, self::HIDDEN_COLUMNS, true)) {
                        continue;
                    }
                    $row[$col] = $this->formatScalar($col, $val);
                }

                if ($record instanceof CashTransaction) {
                    $row['account_name'] = ($it->account?->code ?? '').' - '.($it->account?->name ?? '-');
                    $row['account.code'] = $it->account?->code ?? '-';
                    $row['account.name'] = $it->account?->name ?? '-';
                    $row['notes'] = (string) ($it->notes ?: ($record->description ?: '-'));
                    $row['amount'] = number_format((float) ($it->amount ?? 0), 0, ',', '.');
                } else {
                    $row['item_code'] = $it->item?->code ?? '-';
                    $row['item_name'] = $it->item?->name ?? '-';
                    $row['item.code'] = $it->item?->code ?? '-';
                    $row['item.name'] = $it->item?->name ?? '-';
                    $row['item.barcode'] = $it->item?->barcode ?? '-';
                    $row['unit.symbol'] = $it->item?->unit?->symbol ?? '-';
                    $row['qty'] = number_format((float) ($it->quantity ?? 0), 2, ',', '.');
                    $row['koli'] = (string) ($it->koli ?: '-');
                    $row['unit_price'] = number_format((float) ($it->unit_price ?? $it->unit_cost ?? 0), 0, ',', '.');
                    $row['titipan'] = number_format((float) ($it->titipan ?? 0), 0, ',', '.');
                    $lineTotal = isset($it->subtotal)
                        ? (float) $it->subtotal
                        : round((float) ($it->quantity ?? 0) * (float) ($it->unit_cost ?? $it->unit_price ?? 0), 2);
                    $computedTotal += $lineTotal;
                    $row['subtotal'] = number_format($lineTotal, 0, ',', '.');
                }

                $rows[] = $row;
            }

            if ($grand <= 0 && $computedTotal > 0) {
                $ctx['doc.grand_total'] = number_format($computedTotal, 0, ',', '.');
                $ctx['doc.terbilang'] = NumberHelper::terbilang($computedTotal);
            }
        }

        return [$ctx, $rows];
    }

    /**
     * Build 3-level nested groups (Loop 1 Induk -> Loop 2 Sub-Grup -> Loop 3 Item Detail)
     * for Crystal-Report style nested_loop elements.
     *
     * @param  array<string, string>  $ctx
     * @param  array<int, array<string, string>>  $rows
     * @return array<int, array<string, mixed>>
     */
    public function buildNestedGroups(string $docType, ?Model $record, array $ctx, array $rows): array
    {
        $lv1 = [
            'number' => $ctx['doc.number'] ?? '-',
            'date' => $ctx['doc.date'] ?? '-',
            'partner' => $ctx['partner.name'] ?? '-',
            'grand_total' => $ctx['doc.grand_total'] ?? '0',
            'total_titipan' => $ctx['doc.total_titipan'] ?? '0',
            'status' => $ctx['doc.status'] ?? '-',
        ];

        $cfg = self::DOCS[$docType] ?? self::DOCS['sales_invoice'];
        $items = $record ? ($record->{$cfg['items_relation']} ?? collect()) : collect();

        $grouped = [];
        foreach ($rows as $idx => $row) {
            $itemModel = $items[$idx] ?? null;
            if ($docType === 'cash_voucher') {
                $groupKey = $row['account_name'] ?? 'Umum';
            } else {
                $catName = $itemModel?->item?->category?->name;
                $doNo = $record?->deliveryOrder?->do_number ?? $record?->goodsReceipt?->grn_number ?? null;
                $groupKey = $catName ?: ($doNo ? "Dokumen {$doNo}" : 'Rincian Barang');
            }

            if (! isset($grouped[$groupKey])) {
                $grouped[$groupKey] = [
                    'group_label' => $groupKey,
                    'count' => 0,
                    'qty_raw' => 0.0,
                    'subtotal_raw' => 0.0,
                    'items' => [],
                ];
            }

            $grouped[$groupKey]['items'][] = $row;
            $grouped[$groupKey]['count']++;
            $grouped[$groupKey]['qty_raw'] += (float) ($itemModel?->quantity ?? 0);
            $rawSub = isset($itemModel?->subtotal)
                ? (float) $itemModel->subtotal
                : (isset($itemModel?->amount) ? (float) $itemModel->amount : round((float) ($itemModel?->quantity ?? 0) * (float) ($itemModel?->unit_cost ?? $itemModel?->unit_price ?? 0), 2));
            $grouped[$groupKey]['subtotal_raw'] += $rawSub;
        }

        $children = [];
        foreach ($grouped as $g) {
            $children[] = [
                'group_label' => $g['group_label'],
                'count' => (string) $g['count'],
                'group_qty' => number_format($g['qty_raw'], 2, ',', '.'),
                'group_subtotal' => number_format($g['subtotal_raw'], 0, ',', '.'),
                'items' => $g['items'],
            ];
        }

        if ($children === []) {
            $children[] = [
                'group_label' => 'Rincian Utama',
                'count' => '0',
                'group_qty' => '0,00',
                'group_subtotal' => '0',
                'items' => [],
            ];
        }

        return [
            [
                'lv1' => $lv1,
                'children' => $children,
            ],
        ];
    }

    /**
     * Replace {{key}} placeholders safely.
     *
     * @param  array<string, string>  $ctx
     */
    public function interpolate(string $template, array $ctx): string
    {
        return (string) preg_replace_callback('/\{\{\s*([a-zA-Z0-9_.]+)\s*\}\}/', static function (array $m) use ($ctx): string {
            return $ctx[$m[1]] ?? '';
        }, $template);
    }

    private function formatScalar(string $col, mixed $val): string
    {
        if ($val === null) {
            return '-';
        }
        if (is_bool($val)) {
            return $val ? 'Ya' : 'Tidak';
        }
        if (preg_match('/(price|amount|total|cost|titipan|subtotal|balance)/i', $col) && is_numeric($val)) {
            return number_format((float) $val, 0, ',', '.');
        }
        if (preg_match('/_date$/i', $col) && is_string($val) && $val !== '') {
            try {
                return Carbon::parse($val)->format('d/m/Y');
            } catch (\Throwable) {
                return $val;
            }
        }

        return (string) $val;
    }
}

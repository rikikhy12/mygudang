<?php

namespace App\Services;

use App\Helpers\NumberHelper;
use App\Models\CashTransaction;
use App\Models\DeliveryOrder;
use App\Models\GoodsReceipt;
use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Model;

class PrintBuilderService
{
    public const DOCS = [
        'sales_invoice' => [
            'label' => 'Faktur Penjualan (AR)',
            'model' => SalesInvoice::class,
            'doc_no' => 'invoice_number',
            'default_paper' => 'HALF_A4',
            'default_w' => 210,
            'default_h' => 148,
        ],
        'purchase_invoice' => [
            'label' => 'Faktur Pembelian (AP)',
            'model' => PurchaseInvoice::class,
            'doc_no' => 'invoice_number',
            'default_paper' => 'HALF_A4',
            'default_w' => 210,
            'default_h' => 148,
        ],
        'delivery_order' => [
            'label' => 'Surat Jalan (DO)',
            'model' => DeliveryOrder::class,
            'doc_no' => 'do_number',
            'default_paper' => 'HALF_A4',
            'default_w' => 210,
            'default_h' => 148,
        ],
        'goods_receipt' => [
            'label' => 'Penerimaan Barang (GRN)',
            'model' => GoodsReceipt::class,
            'doc_no' => 'grn_number',
            'default_paper' => 'HALF_A4',
            'default_w' => 210,
            'default_h' => 148,
        ],
        'cash_voucher' => [
            'label' => 'Voucher Kas Masuk / Keluar',
            'model' => CashTransaction::class,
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
        $title = match ($docType) {
            'sales_invoice' => 'FAKTUR PENJUALAN',
            'purchase_invoice' => 'FAKTUR PEMBELIAN',
            'delivery_order' => 'SURAT JALAN (DO)',
            'goods_receipt' => 'BUKTI PENERIMAAN BARANG (GRN)',
            'cash_voucher' => 'BUKTI VOUCHER KAS / BANK',
            default => 'DOKUMEN',
        };

        $tableCols = match ($docType) {
            'sales_invoice' => [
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

    /**
     * @return array<string, array<string, string>>
     */
    public function variableCatalog(): array
    {
        return [
            'Perusahaan' => [
                '{{company.name}}' => 'Nama Perusahaan',
                '{{company.tagline}}' => 'Tagline Usaha',
                '{{company.address}}' => 'Alamat Perusahaan',
                '{{company.phone}}' => 'Telepon Perusahaan',
                '{{company.email}}' => 'Email Perusahaan',
                '{{company.bank_info}}' => 'Info Rekening Bank',
                '{{company.logo_url}}' => 'URL Logo Perusahaan',
            ],
            'Dokumen' => [
                '{{doc.number}}' => 'Nomor Dokumen',
                '{{doc.date}}' => 'Tanggal Dokumen',
                '{{doc.due_date}}' => 'Jatuh Tempo',
                '{{doc.status}}' => 'Status Dokumen',
                '{{doc.notes}}' => 'Catatan / Keterangan',
                '{{doc.subtotal}}' => 'Subtotal',
                '{{doc.total_titipan}}' => 'Total Titipan',
                '{{doc.tax_amount}}' => 'Nominal PPN',
                '{{doc.grand_total}}' => 'Grand Total',
                '{{doc.terbilang}}' => 'Terbilang Rupiah',
                '{{doc.creator}}' => 'Dibuat Oleh',
            ],
            'Rekanan' => [
                '{{partner.code}}' => 'Kode Pelanggan / Supplier',
                '{{partner.name}}' => 'Nama Pelanggan / Supplier',
                '{{partner.address}}' => 'Alamat Rekanan',
                '{{partner.phone}}' => 'Telepon Rekanan',
            ],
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
     * Build flattened context and line rows for Print Builder preview & rendering.
     *
     * @return array{0: array<string, string>, 1: array<int, array<string, string>>}
     */
    public function buildContext(string $docType, ?Model $record): array
    {
        $logoPath = (string) Setting::get('company_logo', 'assets/media/logos/Logosg.png');
        $ctx = [
            'company.name' => (string) Setting::get('company_name', 'RIZAL STORE - MYGUDANG ERP'),
            'company.tagline' => (string) Setting::get('company_tagline', 'Supplies Daging & Enterprise Logistics'),
            'company.address' => (string) Setting::get('company_address', 'Cikupa'),
            'company.phone' => (string) Setting::get('company_phone', '021-5550100'),
            'company.email' => (string) Setting::get('company_email', 'billing@mygudang.com'),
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

        if ($record instanceof SalesInvoice) {
            $record->loadMissing(['customer', 'creator', 'items.item.unit']);
            $ctx['doc.number'] = (string) $record->invoice_number;
            $ctx['doc.date'] = $record->invoice_date?->format('d/m/Y') ?? '-';
            $ctx['doc.due_date'] = $record->due_date?->format('d/m/Y') ?? '-';
            $ctx['doc.status'] = strtoupper((string) $record->status);
            $ctx['doc.notes'] = (string) ($record->notes ?: $ctx['company.bank_info']);
            $ctx['doc.subtotal'] = number_format((float) $record->subtotal, 0, ',', '.');
            $ctx['doc.total_titipan'] = number_format((float) ($record->total_titipan ?? 0), 0, ',', '.');
            $ctx['doc.tax_amount'] = number_format((float) $record->tax_amount, 0, ',', '.');
            $ctx['doc.grand_total'] = number_format((float) $record->grand_total, 0, ',', '.');
            $ctx['doc.terbilang'] = NumberHelper::terbilang((float) $record->grand_total);
            $ctx['doc.creator'] = $record->creator?->name ?? 'Admin';
            $ctx['partner.code'] = $record->customer?->code ?? '-';
            $ctx['partner.name'] = $record->customer?->name ?? '-';
            $ctx['partner.address'] = $record->customer?->address ?? '-';
            $ctx['partner.phone'] = $record->customer?->phone ?? '-';

            foreach ($record->items as $idx => $it) {
                $rows[] = [
                    'no' => (string) ($idx + 1),
                    'item_code' => $it->item?->code ?? '-',
                    'item_name' => $it->item?->name ?? '-',
                    'qty' => number_format((float) $it->quantity, 2, ',', '.'),
                    'koli' => (string) ($it->koli ?: '-'),
                    'unit_price' => number_format((float) $it->unit_price, 0, ',', '.'),
                    'titipan' => number_format((float) ($it->titipan ?? 0), 0, ',', '.'),
                    'subtotal' => number_format((float) $it->subtotal, 0, ',', '.'),
                ];
            }
        } elseif ($record instanceof PurchaseInvoice) {
            $record->loadMissing(['supplier', 'creator', 'items.item.unit']);
            $ctx['doc.number'] = (string) $record->invoice_number;
            $ctx['doc.date'] = $record->invoice_date?->format('d/m/Y') ?? '-';
            $ctx['doc.due_date'] = $record->due_date?->format('d/m/Y') ?? '-';
            $ctx['doc.status'] = strtoupper((string) $record->status);
            $ctx['doc.notes'] = (string) ($record->notes ?: '-');
            $ctx['doc.subtotal'] = number_format((float) $record->subtotal, 0, ',', '.');
            $ctx['doc.tax_amount'] = number_format((float) $record->tax_amount, 0, ',', '.');
            $ctx['doc.grand_total'] = number_format((float) $record->grand_total, 0, ',', '.');
            $ctx['doc.terbilang'] = NumberHelper::terbilang((float) $record->grand_total);
            $ctx['doc.creator'] = $record->creator?->name ?? 'Admin';
            $ctx['partner.code'] = $record->supplier?->code ?? '-';
            $ctx['partner.name'] = $record->supplier?->name ?? '-';
            $ctx['partner.address'] = $record->supplier?->address ?? '-';
            $ctx['partner.phone'] = $record->supplier?->phone ?? '-';

            foreach ($record->items as $idx => $it) {
                $rows[] = [
                    'no' => (string) ($idx + 1),
                    'item_code' => $it->item?->code ?? '-',
                    'item_name' => $it->item?->name ?? '-',
                    'qty' => number_format((float) $it->quantity, 2, ',', '.'),
                    'koli' => (string) ($it->koli ?: '-'),
                    'unit_price' => number_format((float) $it->unit_price, 0, ',', '.'),
                    'subtotal' => number_format((float) $it->subtotal, 0, ',', '.'),
                ];
            }
        } elseif ($record instanceof DeliveryOrder) {
            $record->loadMissing(['customer', 'creator', 'items.item.unit']);
            $ctx['doc.number'] = (string) $record->do_number;
            $ctx['doc.date'] = $record->delivery_date?->format('d/m/Y') ?? '-';
            $ctx['doc.status'] = strtoupper((string) $record->status);
            $ctx['doc.notes'] = (string) ($record->notes ?: '-');
            $ctx['doc.creator'] = $record->creator?->name ?? 'Admin';
            $ctx['partner.code'] = $record->customer?->code ?? '-';
            $ctx['partner.name'] = $record->customer?->name ?? '-';
            $ctx['partner.address'] = $record->customer?->address ?? '-';
            $ctx['partner.phone'] = $record->customer?->phone ?? '-';

            foreach ($record->items as $idx => $it) {
                $rows[] = [
                    'no' => (string) ($idx + 1),
                    'item_code' => $it->item?->code ?? '-',
                    'item_name' => $it->item?->name ?? '-',
                    'qty' => number_format((float) $it->quantity, 2, ',', '.'),
                    'koli' => (string) ($it->koli ?: '-'),
                    'subtotal' => '-',
                ];
            }
        } elseif ($record instanceof GoodsReceipt) {
            $record->loadMissing(['supplier', 'creator', 'items.item.unit']);
            $ctx['doc.number'] = (string) $record->grn_number;
            $ctx['doc.date'] = $record->receipt_date?->format('d/m/Y') ?? '-';
            $ctx['doc.status'] = strtoupper((string) $record->status);
            $ctx['doc.notes'] = (string) ($record->notes ?: '-');
            $ctx['doc.creator'] = $record->creator?->name ?? 'Admin';
            $ctx['partner.code'] = $record->supplier?->code ?? '-';
            $ctx['partner.name'] = $record->supplier?->name ?? '-';
            $ctx['partner.address'] = $record->supplier?->address ?? '-';
            $ctx['partner.phone'] = $record->supplier?->phone ?? '-';

            $total = 0.0;
            foreach ($record->items as $idx => $it) {
                $line = round((float) $it->quantity * (float) $it->unit_cost, 2);
                $total += $line;
                $rows[] = [
                    'no' => (string) ($idx + 1),
                    'item_code' => $it->item?->code ?? '-',
                    'item_name' => $it->item?->name ?? '-',
                    'qty' => number_format((float) $it->quantity, 2, ',', '.'),
                    'koli' => (string) ($it->koli ?: '-'),
                    'subtotal' => number_format($line, 0, ',', '.'),
                ];
            }
            $ctx['doc.grand_total'] = number_format($total, 0, ',', '.');
            $ctx['doc.terbilang'] = NumberHelper::terbilang($total);
        } elseif ($record instanceof CashTransaction) {
            $record->loadMissing(['account', 'targetAccount', 'contact', 'creator', 'items.account']);
            $total = (float) ($record->total_amount ?: $record->items->sum('amount'));
            $ctx['doc.number'] = (string) $record->transaction_number;
            $ctx['doc.date'] = $record->transaction_date?->format('d/m/Y') ?? '-';
            $ctx['doc.status'] = strtoupper((string) ($record->status ?: 'POSTED'));
            $ctx['doc.notes'] = (string) ($record->description ?: '-');
            $ctx['doc.grand_total'] = number_format($total, 0, ',', '.');
            $ctx['doc.terbilang'] = NumberHelper::terbilang($total);
            $ctx['doc.creator'] = $record->creator?->name ?? 'Kasir';
            $ctx['partner.code'] = $record->contact?->code ?? '-';
            $ctx['partner.name'] = $record->contact?->name ?? '-';
            $ctx['partner.address'] = $record->contact?->address ?? '-';
            $ctx['partner.phone'] = $record->contact?->phone ?? '-';

            if ($record->items->isNotEmpty()) {
                foreach ($record->items as $idx => $it) {
                    $rows[] = [
                        'no' => (string) ($idx + 1),
                        'account_name' => ($it->account?->code ?? '').' - '.($it->account?->name ?? '-'),
                        'notes' => (string) ($it->notes ?: ($record->description ?: '-')),
                        'amount' => number_format((float) $it->amount, 0, ',', '.'),
                    ];
                }
            } else {
                $rows[] = [
                    'no' => '1',
                    'account_name' => ($record->targetAccount?->code ?? '').' - '.($record->targetAccount?->name ?? 'Transfer Kas/Bank'),
                    'notes' => (string) ($record->description ?: 'Transfer internal'),
                    'amount' => number_format($total, 0, ',', '.'),
                ];
            }
        }

        return [$ctx, $rows];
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
}

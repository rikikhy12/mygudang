<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @php
        $typeLabel = match ($transaction->type) {
            'cash_in' => 'BUKTI KAS / BANK MASUK',
            'cash_out' => 'BUKTI KAS / BANK KELUAR',
            'transfer' => 'BUKTI TRANSFER KAS / BANK',
            default => 'BUKTI TRANSAKSI KAS',
        };
        $totalAmount = (float) ($transaction->total_amount ?: ($transaction->items ? $transaction->items->sum('amount') : 0));
        $statusLabel = strtoupper($transaction->status ?? 'POSTED');
        $mainBranch = \App\Models\Branch::where('is_main', true)->first() ?: \App\Models\Branch::first();
        $companyName = \App\Models\Setting::get('company_name', 'RIZAL STORE - MYGUDANG ERP');
        $companyLogo = \App\Models\Setting::get('company_logo', 'assets/media/logos/Logosg.png');
        $companyAddr = \App\Models\Setting::get('company_address', $mainBranch?->address ?? '');
        $companyPhone = \App\Models\Setting::get('company_phone', $mainBranch?->phone ?? '');
        $branchSub = trim(($companyAddr ?: ($mainBranch?->name ?? 'Sistem Keuangan & Gudang')) . ($companyPhone ? ' | Telp: ' . $companyPhone : ''));
    @endphp
    <title>Cetak {{ $transaction->transaction_number }} - {{ $companyName }}</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background-color: #f1f5f9;
            color: #0f172a;
            font-size: 10px;
            line-height: 1.3;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .print-toolbar {
            position: sticky;
            top: 0;
            z-index: 50;
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            padding: 10px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.05);
        }

        .toolbar-info {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 12px;
            font-weight: 600;
            color: #1e293b;
        }

        .size-pill {
            font-size: 11px;
            font-weight: 600;
            color: #1e40af;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            padding: 2px 8px;
            border-radius: 999px;
        }

        .toolbar-actions {
            display: flex;
            gap: 8px;
        }

        .btn-action {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
        }

        .btn-back {
            background: #f8fafc;
            color: #475569;
            border-color: #cbd5e1;
        }

        .btn-print {
            background: #2563eb;
            color: #ffffff;
        }

        .sheet-preview {
            padding: 18px 12px 32px;
            display: flex;
            justify-content: center;
        }

        /* Compact 1/3 A4 Cash Voucher Slip (297mm / 3 ~= 92mm printable slot) */
        .voucher-slip {
            width: 196mm;
            max-height: 92mm;
            overflow: hidden;
            background: #ffffff;
            border: 1px solid #94a3b8;
            padding: 4.5mm 6mm;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.08);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            page-break-inside: avoid;
        }

        .slip-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 1.5px solid #0f172a;
            padding-bottom: 2.5mm;
            margin-bottom: 2.5mm;
        }

        .brand-title {
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 0.3px;
            color: #0f172a;
        }

        .brand-sub {
            font-size: 8.5px;
            color: #475569;
            margin-top: 1px;
        }

        .doc-head-right {
            text-align: right;
        }

        .doc-type {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.4px;
            color: #1e3a8a;
        }

        .doc-num-row {
            font-size: 9.5px;
            margin-top: 1px;
            color: #0f172a;
        }

        .status-chip {
            display: inline-block;
            font-size: 8px;
            font-weight: 700;
            padding: 1px 5px;
            border: 1px solid #16a34a;
            color: #15803d;
            background: #f0fdf4;
            border-radius: 3px;
            margin-left: 4px;
            vertical-align: middle;
        }

        .meta-grid {
            display: grid;
            grid-template-columns: 1.15fr 0.85fr;
            gap: 2px 12px;
            font-size: 9.5px;
            margin-bottom: 2.5mm;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            padding: 2mm 3mm;
        }

        .meta-row {
            display: flex;
            gap: 4px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .meta-label {
            color: #475569;
            min-width: 78px;
        }

        .meta-val {
            font-weight: 600;
            color: #0f172a;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .slip-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 2.5mm;
            font-size: 9.5px;
        }

        .slip-table th {
            background: #e2e8f0;
            color: #0f172a;
            font-weight: 700;
            text-align: left;
            padding: 1.5mm 2.5mm;
            border: 1px solid #94a3b8;
            font-size: 8.5px;
            text-transform: uppercase;
        }

        .slip-table td {
            padding: 1.4mm 2.5mm;
            border: 1px solid #cbd5e1;
            vertical-align: top;
        }

        .text-center {
            text-align: center !important;
        }

        .text-right {
            text-align: right !important;
        }

        .slip-summary {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            background: #f8fafc;
            border: 1px solid #94a3b8;
            padding: 1.8mm 3mm;
            margin-bottom: 2.5mm;
        }

        .terbilang-wrap {
            font-size: 9px;
            color: #334155;
            flex: 1;
        }

        .terbilang-wrap strong {
            color: #0f172a;
        }

        .total-box {
            text-align: right;
            white-space: nowrap;
            border-left: 1px solid #cbd5e1;
            padding-left: 10px;
        }

        .total-label {
            font-size: 8px;
            font-weight: 700;
            color: #475569;
            text-transform: uppercase;
        }

        .total-val {
            font-size: 12px;
            font-weight: 800;
            color: #0f172a;
        }

        .slip-signatures {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 8px;
            text-align: center;
            font-size: 8.5px;
        }

        .sig-col {
            border-top: 1px dashed #cbd5e1;
            padding-top: 1.5mm;
        }

        .sig-title {
            color: #475569;
            font-weight: 600;
        }

        .sig-space {
            height: 8.5mm;
        }

        .sig-name {
            font-weight: 700;
            color: #0f172a;
            border-top: 1px solid #94a3b8;
            display: inline-block;
            min-width: 110px;
            padding-top: 1px;
        }

        .cut-guide {
            width: 196mm;
            margin: 6px auto 0;
            border-top: 1px dashed #94a3b8;
            text-align: center;
            font-size: 9px;
            color: #64748b;
            padding-top: 3px;
        }

        @page {
            size: A4 portrait;
            margin: 6mm 7mm;
        }

        @media print {
            body {
                background: #ffffff;
            }

            .print-toolbar,
            .cut-guide {
                display: none !important;
            }

            .sheet-preview {
                padding: 0;
                display: block;
            }

            .voucher-slip {
                width: 100%;
                max-width: none;
                max-height: 92mm;
                box-shadow: none;
                border: 1px solid #475569;
                margin: 0;
            }
        }
    </style>
</head>
<body>
    <div class="print-toolbar">
        <div class="toolbar-info">
            <span>{{ $typeLabel }} &mdash; {{ $transaction->transaction_number }}</span>
            <span class="size-pill">Format Ringkas 1/3 A4 (Maks. 92mm)</span>
        </div>
        <div class="toolbar-actions">
            <a href="{{ route('finance.show', $transaction->id) }}" class="btn-action btn-back">
                <i class="bi bi-arrow-left"></i> Kembali
            </a>
            <button type="button" onclick="window.print()" class="btn-action btn-print">
                <i class="bi bi-printer-fill"></i> Cetak Voucher
            </button>
        </div>
    </div>

    <div class="sheet-preview">
        <div>
            <div class="voucher-slip" id="cash-voucher-slip">
                <div>
                    <div class="slip-header">
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <img src="{{ asset($companyLogo) }}" alt="Logo" style="width: 28px; height: 28px; object-fit: contain;" />
                            <div>
                                <div class="brand-title">{{ $companyName }}</div>
                                <div class="brand-sub">{{ $branchSub }}</div>
                            </div>
                        </div>
                        <div class="doc-head-right">
                            <div class="doc-type">{{ $typeLabel }}</div>
                            <div class="doc-num-row">
                                No: <strong>{{ $transaction->transaction_number }}</strong>
                                &nbsp;|&nbsp;
                                Tgl: <strong>{{ $transaction->transaction_date ? \Carbon\Carbon::parse($transaction->transaction_date)->format('d/m/Y') : '-' }}</strong>
                                <span class="status-chip">{{ $statusLabel }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="meta-grid">
                        <div class="meta-row">
                            <span class="meta-label">Kas / Bank</span>
                            <span class="meta-val">: {{ $transaction->account ? $transaction->account->code . ' - ' . $transaction->account->name : '-' }}</span>
                        </div>
                        <div class="meta-row">
                            <span class="meta-label">No. Referensi</span>
                            <span class="meta-val">: {{ $transaction->reference_no ?: '-' }}</span>
                        </div>
                        <div class="meta-row">
                            <span class="meta-label">{{ $transaction->type === 'cash_in' ? 'Diterima Dari' : ($transaction->type === 'cash_out' ? 'Dibayar Kepada' : 'Rekanan') }}</span>
                            <span class="meta-val">: {{ $transaction->contact ? $transaction->contact->name : '-' }}</span>
                        </div>
                        <div class="meta-row">
                            <span class="meta-label">Keterangan</span>
                            <span class="meta-val">: {{ $transaction->description ?: '-' }}</span>
                        </div>
                    </div>

                    <table class="slip-table">
                        <thead>
                            <tr>
                                <th class="text-center" style="width: 26px;">No</th>
                                <th style="width: 34%;">Akun Lawan / Tujuan</th>
                                <th>Uraian Transaksi</th>
                                <th class="text-right" style="width: 115px;">Nominal (Rp)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @if($transaction->items && $transaction->items->count() > 0)
                                @foreach($transaction->items->take(4) as $idx => $item)
                                    <tr>
                                        <td class="text-center">{{ $idx + 1 }}</td>
                                        <td>
                                            <strong>{{ $item->account ? $item->account->code : '-' }}</strong>
                                            {{ $item->account ? ' - ' . $item->account->name : '' }}
                                        </td>
                                        <td>{{ $item->notes ?: ($transaction->description ?: '-') }}</td>
                                        <td class="text-right"><strong>Rp {{ number_format((float) $item->amount, 0, ',', '.') }}</strong></td>
                                    </tr>
                                @endforeach
                                @if($transaction->items->count() > 4)
                                    @php
                                        $extraCount = $transaction->items->count() - 4;
                                        $extraSum = (float) $transaction->items->slice(4)->sum('amount');
                                    @endphp
                                    <tr>
                                        <td class="text-center">+</td>
                                        <td colspan="2"><em>{{ $extraCount }} rincian pos lainnya (lihat detail sistem)</em></td>
                                        <td class="text-right"><strong>Rp {{ number_format($extraSum, 0, ',', '.') }}</strong></td>
                                    </tr>
                                @endif
                            @else
                                <tr>
                                    <td class="text-center">1</td>
                                    <td>
                                        <strong>{{ $transaction->targetAccount ? $transaction->targetAccount->code : '-' }}</strong>
                                        {{ $transaction->targetAccount ? ' - ' . $transaction->targetAccount->name : 'Akun Transfer Kas/Bank' }}
                                    </td>
                                    <td>{{ $transaction->description ?: 'Transfer internal kas & bank' }}</td>
                                    <td class="text-right"><strong>Rp {{ number_format($totalAmount, 0, ',', '.') }}</strong></td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>

                <div>
                    <div class="slip-summary">
                        <div class="terbilang-wrap">
                            <strong>Terbilang:</strong> # {{ \App\Helpers\NumberHelper::terbilang($totalAmount) }} Rupiah #
                        </div>
                        <div class="total-box">
                            <div class="total-label">Total Voucher</div>
                            <div class="total-val">Rp {{ number_format($totalAmount, 0, ',', '.') }}</div>
                        </div>
                    </div>

                    <div class="slip-signatures">
                        <div class="sig-col">
                            <div class="sig-title">{{ $transaction->type === 'cash_in' ? 'Penyetor' : 'Penerima' }}</div>
                            <div class="sig-space"></div>
                            <div class="sig-name">{{ $transaction->contact ? $transaction->contact->name : '( .......................... )' }}</div>
                        </div>
                        <div class="sig-col">
                            <div class="sig-title">Kasir / Dibuat Oleh</div>
                            <div class="sig-space"></div>
                            <div class="sig-name">{{ $transaction->creator ? $transaction->creator->name : 'Kasir' }}</div>
                        </div>
                        <div class="sig-col">
                            <div class="sig-title">Disetujui Oleh</div>
                            <div class="sig-space"></div>
                            <div class="sig-name">( Supervisor / Finance )</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="cut-guide">&#9986; Garis potong kertas (tinggi slip maksimal 92mm = 1/3 halaman A4, 1 A4 muat 3 lembar kas keluar)</div>
        </div>
    </div>
</body>
</html>

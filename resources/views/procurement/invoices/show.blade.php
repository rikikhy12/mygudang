@extends('layouts.app')

@section('title', 'Tagihan ' . $invoice->invoice_number)
@section('page_title', 'Detail Faktur Tagihan: ' . $invoice->invoice_number)

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <a href="{{ route('procurement.invoices.index') }}" class="btn btn-sm btn-light-primary fw-semibold">
            <i class="bi bi-arrow-left me-1"></i> Kembali ke Daftar Tagihan
        </a>
    </div>

    <div class="d-flex gap-2 flex-wrap">
        @if($invoice->status === 'draft' && auth()->user()?->hasPermission('edit_procurement_invoices'))
            <form method="POST" action="{{ route('procurement.invoices.confirm', $invoice->id) }}" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-sm btn-success fw-semibold">
                    <i class="bi bi-check2-circle me-1"></i> Konfirmasi Faktur &amp; Catat Hutang
                </button>
            </form>
        @endif
        @if(!in_array($invoice->status, ['paid', 'cancelled'], true) && auth()->user()?->hasPermission('edit_procurement_invoices'))
            <a href="{{ route('procurement.invoices.edit', $invoice->id) }}" class="btn btn-sm btn-primary">
                <i class="bi bi-pencil-square me-1"></i> Edit Faktur Tagihan
            </a>
        @endif
        @if($invoice->isConfirmed() && $invoice->remaining_balance > 0 && auth()->user()?->hasPermission('create_finance_cash_out'))
            <a href="{{ route('finance.cash-out.create', ['purchase_invoice_id' => $invoice->id]) }}" class="btn btn-sm btn-danger">
                <i class="bi bi-cash me-1"></i> Bayar Kas Keluar
            </a>
        @endif
        @if(! in_array($invoice->status, ['paid', 'cancelled'], true) && (float) $invoice->paid_amount <= 0 && (auth()->user()?->hasPermission('edit_procurement_invoices') || auth()->user()?->hasPermission('delete_procurement_invoices')))
            <form method="POST" action="{{ route('procurement.invoices.cancel', $invoice->id) }}" class="d-inline" onsubmit="return confirm('Yakin ingin membatalkan faktur pembelian {{ $invoice->invoice_number }}? Stok langsung dan jurnal pembalik akan diproses otomatis.');">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-danger">
                    <i class="bi bi-x-circle me-1"></i> Batalkan Faktur
                </button>
            </form>
        @endif
        @if(auth()->user()?->hasPermission('print_procurement_invoices') || auth()->user()?->hasPermission('view_procurement_invoices'))
        <a href="{{ route('procurement.invoices.print', $invoice->id) }}" target="_blank" class="btn btn-sm btn-info text-white">
            <i class="bi bi-printer me-1"></i> Cetak Tagihan
        </a>
        @endif
    </div>
</div>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-transparent border-bottom py-3 d-flex justify-content-between align-items-center">
        <div>
            <h3 class="card-title fs-4 fw-bold text-gray-900 m-0">{{ $invoice->invoice_number }}</h3>
            <div class="fs-7 text-muted mt-1">
                Tanggal: <strong>{{ $invoice->invoice_date->format('d F Y') }}</strong> | Jatuh Tempo: <strong>{{ $invoice->due_date->format('d F Y') }}</strong>
            </div>
        </div>
        <div>
            @if($invoice->status === 'draft')
                <span class="badge badge-light-secondary fw-bold px-3 py-2">Draft (Belum Konfirmasi Hutang)</span>
            @elseif($invoice->status === 'cancelled')
                <span class="badge badge-light-dark fw-bold px-3 py-2">Dibatalkan</span>
            @elseif($invoice->status === 'paid')
                <span class="badge badge-light-success fw-bold px-3 py-2">Lunas (Paid)</span>
            @elseif($invoice->status === 'partial')
                <span class="badge badge-light-warning fw-bold px-3 py-2">Sebagian (Partial)</span>
            @else
                <span class="badge badge-light-danger fw-bold px-3 py-2">Belum Dibayar (Unpaid)</span>
            @endif
        </div>
    </div>

    <div class="card-body p-4">
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="bg-light p-3 rounded-3 h-100 border border-gray-200">
                    <div class="fs-8 fw-bold text-muted text-uppercase">Pemasok (Supplier)</div>
                    <div class="fs-6 fw-bold text-gray-900 mt-1">{{ $invoice->supplier->name }}</div>
                    <div class="fs-7 text-muted mt-1">No Faktur Supplier: <strong>{{ $invoice->supplier_invoice_number ?: '-' }}</strong></div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="bg-light p-3 rounded-3 h-100 border border-gray-200">
                    <div class="fs-8 fw-bold text-muted text-uppercase">Dokumen Referensi</div>
                    <div class="fs-7 text-gray-700 mt-2">
                        PO: @if($invoice->purchaseOrder)<a href="{{ route('procurement.po.show', $invoice->purchase_order_id) }}" class="text-primary fw-bold">{{ $invoice->purchaseOrder->po_number }}</a>@else - @endif
                    </div>
                    <div class="fs-7 text-gray-700 mt-1">
                        GRN: @if($invoice->goodsReceipt)<a href="{{ route('procurement.grn.show', $invoice->goods_receipt_id) }}" class="text-primary fw-bold">{{ $invoice->goodsReceipt->grn_number }}</a>@else <span class="badge badge-light-primary fs-8">Direct (Tanpa GRN)</span> @endif
                    </div>
                    <div class="fs-7 text-gray-700 mt-1">
                        Gudang: <strong>{{ $invoice->warehouse?->name ?? $invoice->goodsReceipt?->warehouse?->name ?? '-' }}</strong>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="bg-light-primary p-3 rounded-3 h-100 border border-primary border-dashed">
                    <div class="fs-8 fw-bold text-primary text-uppercase">Jurnal &amp; Konfirmasi Hutang</div>
                    @if($invoice->journal)
                        <div class="fs-6 fw-bold text-success mt-1">
                            <a href="{{ route('accounting.journals.show', $invoice->journal_id) }}" class="text-success">{{ $invoice->journal->journal_number }}</a>
                        </div>
                        <div class="fs-7 text-muted mt-1">Terposting ke Buku Besar</div>
                    @elseif($invoice->isDraft())
                        <div class="fs-7 text-warning fw-semibold mt-1">Belum dikonfirmasi (Hutang usaha &amp; jurnal belum dicatat)</div>
                    @else
                        <div class="fs-7 text-muted mt-1">-</div>
                    @endif
                    @if($invoice->confirmed_at)
                        <div class="fs-8 text-muted mt-2">
                            Dikonfirmasi: <strong>{{ $invoice->confirmed_at->format('d/m/Y H:i') }}</strong>
                            @if($invoice->confirmedBy)
                                oleh <strong>{{ $invoice->confirmedBy->name }}</strong>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-row-dashed table-row-gray-200 align-middle gs-4 gy-3 fs-7 dataTable no-footer table">
                <thead>
                    <tr class="fw-bold text-muted text-uppercase fs-8 bg-light text-nowrap">
                        <th class="ps-3 py-3" style="width: 50px;">No.</th>
                        <th>Kode & Nama Barang</th>
                        <th class="text-center">Jumlah (Qty)</th>
                        <th class="text-center">Koli</th>
                        <th class="text-end">Harga Satuan</th>
                        <th class="text-end pe-3">Subtotal</th>
                    </tr>
                </thead>
                <tbody class="text-gray-700 fw-semibold">
                    @foreach($invoice->items as $idx => $item)
                    <tr>
                        <td class="ps-3">{{ $idx + 1 }}</td>
                        <td><strong class="text-gray-900">{{ $item->item->code }}</strong> - {{ $item->item->name }}</td>
                        <td class="text-center">{{ abs(round((float) $item->quantity, 2) - round((float) $item->quantity)) < 0.001 ? number_format((float) $item->quantity, 0, ',', '.') : rtrim(rtrim(number_format((float) $item->quantity, 2, ',', '.'), '0'), ',') }} {{ $item->item->unit->symbol }}</td>
                        <td class="text-center fw-bold text-primary">{{ ($item->koli !== null && $item->koli !== '') ? $item->koli : '-' }}</td>
                        <td class="text-end">Rp {{ number_format($item->unit_price, 0, ',', '.') }}</td>
                        <td class="text-end pe-3 fw-bold text-gray-900">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="d-flex justify-content-end mt-4">
            <div class="card bg-light border border-gray-200 p-3" style="min-width: 340px;">
                <div class="d-flex justify-content-between align-items-center mb-2 fs-7 text-muted">
                    <span>Subtotal:</span>
                    <span class="text-gray-800 fw-semibold">Rp {{ number_format($invoice->subtotal, 0, ',', '.') }}</span>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-2 fs-7 text-muted">
                    <span>PPN:</span>
                    <span class="text-gray-800 fw-semibold">Rp {{ number_format($invoice->tax_amount, 0, ',', '.') }}</span>
                </div>
                <div class="d-flex justify-content-between align-items-center py-2 border-top fs-7 text-gray-800 fw-bold">
                    <span>Total Tagihan:</span>
                    <span>Rp {{ number_format($invoice->grand_total, 0, ',', '.') }}</span>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-2 fs-7 text-success fw-semibold">
                    <span>Sudah Dibayar:</span>
                    <span>Rp {{ number_format($invoice->paid_amount, 0, ',', '.') }}</span>
                </div>
                <div class="d-flex justify-content-between align-items-center pt-2 border-top fs-6 fw-bold text-danger">
                    <span>Sisa Hutang:</span>
                    <span>Rp {{ number_format($invoice->remaining_balance, 0, ',', '.') }}</span>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

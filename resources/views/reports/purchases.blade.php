@extends('layouts.app')

@section('title', 'Laporan Pembelian')
@section('page_title', 'Laporan Pembelian & Tagihan Supplier (AP)')

@section('content')
<div class="row g-4 mb-5">
    <div class="col-md-3">
        <div class="card card-flush shadow-sm h-100"><div class="card-body p-4">
            <div class="text-muted fs-8 fw-semibold">Total Pembelian (Grand Total)</div>
            <div class="fs-3 fw-bolder text-gray-900 mt-1">Rp {{ number_format($totalGrand, 0, ',', '.') }}</div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card card-flush shadow-sm h-100"><div class="card-body p-4">
            <div class="text-muted fs-8 fw-semibold">Total PPN Masukan</div>
            <div class="fs-3 fw-bolder text-info mt-1">Rp {{ number_format($totalTax, 0, ',', '.') }}</div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card card-flush shadow-sm h-100"><div class="card-body p-4">
            <div class="text-muted fs-8 fw-semibold">Sudah Dibayar</div>
            <div class="fs-3 fw-bolder text-success mt-1">Rp {{ number_format($totalPaid, 0, ',', '.') }}</div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card card-flush shadow-sm h-100"><div class="card-body p-4">
            <div class="text-muted fs-8 fw-semibold">Sisa Hutang (AP)</div>
            <div class="fs-3 fw-bolder text-danger mt-1">Rp {{ number_format($totalRemaining, 0, ',', '.') }}</div>
        </div></div>
    </div>
</div>

<div class="card card-flush shadow-sm">
    <div class="card-header py-4 flex-wrap gap-2">
        <div class="card-title d-flex align-items-center gap-3">
            <span class="symbol symbol-35px symbol-circle bg-light-primary text-primary d-inline-flex align-items-center justify-content-center">
                <i class="ki-outline ki-bill fs-4 text-primary"></i>
            </span>
            <div class="d-flex flex-column">
                <h4 class="fw-bold text-gray-900 m-0">Laporan Pembelian Supplier</h4>
                <span class="text-muted fs-8 fw-semibold">Periode {{ \Carbon\Carbon::parse($startDate)->format('d/m/Y') }} s/d {{ \Carbon\Carbon::parse($endDate)->format('d/m/Y') }}</span>
            </div>
        </div>
        <div class="card-toolbar">
            <a href="{{ route('procurement.reports.purchases.print', request()->query()) }}" target="_blank" class="btn btn-sm btn-primary fw-bold">
                <i class="ki-outline ki-printer fs-5 me-1"></i> Cetak Laporan
            </a>
        </div>
    </div>

    <div class="card-body">
        <form method="GET" action="{{ route('procurement.reports.purchases') }}" class="row g-3 mb-5 p-4 rounded-3 bg-light border border-gray-200 align-items-end">
            <div class="col-md-2">
                <label class="form-label">Dari Tanggal</label>
                <input type="date" name="start_date" class="form-control form-control-sm" value="{{ $startDate }}" />
            </div>
            <div class="col-md-2">
                <label class="form-label">Sampai Tanggal</label>
                <input type="date" name="end_date" class="form-control form-control-sm" value="{{ $endDate }}" />
            </div>
            <div class="col-md-4">
                <label class="form-label">Supplier</label>
                <select name="supplier_id" class="form-select form-select-sm" data-control="select2">
                    <option value="">Semua Supplier</option>
                    @foreach($suppliers as $s)
                        <option value="{{ $s->id }}" {{ $supplierId == $s->id ? 'selected' : '' }}>{{ $s->code }} - {{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">Aktif (Non-Batal)</option>
                    <option value="draft" {{ $status === 'draft' ? 'selected' : '' }}>Draft</option>
                    <option value="unpaid" {{ $status === 'unpaid' ? 'selected' : '' }}>Belum Lunas</option>
                    <option value="partial" {{ $status === 'partial' ? 'selected' : '' }}>Sebagian</option>
                    <option value="paid" {{ $status === 'paid' ? 'selected' : '' }}>Lunas</option>
                    <option value="cancelled" {{ $status === 'cancelled' ? 'selected' : '' }}>Dibatalkan</option>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-sm btn-primary fw-bold w-100">Filter</button>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-row-dashed table-row-gray-200 align-middle fs-7 dataTable">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>No. Tagihan</th>
                        <th>No. Faktur Supplier</th>
                        <th>Supplier</th>
                        <th>GRN</th>
                        <th class="text-end">Subtotal</th>
                        <th class="text-end">PPN</th>
                        <th class="text-end">Grand Total</th>
                        <th class="text-end">Dibayar</th>
                        <th class="text-end">Sisa Hutang</th>
                        <th class="text-center">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($invoices as $inv)
                        <tr>
                            <td class="text-nowrap">{{ $inv->invoice_date?->format('d/m/Y') }}</td>
                            <td class="fw-bold text-primary text-nowrap">{{ $inv->invoice_number }}</td>
                            <td>{{ $inv->supplier_invoice_number ?: '-' }}</td>
                            <td>{{ $inv->supplier?->name ?: '-' }}</td>
                            <td>{{ $inv->goodsReceipt?->grn_number ?: 'Langsung' }}</td>
                            <td class="text-end">Rp {{ number_format((float) $inv->subtotal, 0, ',', '.') }}</td>
                            <td class="text-end">Rp {{ number_format((float) $inv->tax_amount, 0, ',', '.') }}</td>
                            <td class="text-end fw-bold">Rp {{ number_format((float) $inv->grand_total, 0, ',', '.') }}</td>
                            <td class="text-end text-success">Rp {{ number_format((float) $inv->paid_amount, 0, ',', '.') }}</td>
                            <td class="text-end text-danger fw-bold">Rp {{ number_format((float) $inv->remaining_balance, 0, ',', '.') }}</td>
                            <td class="text-center"><span class="badge badge-light-primary text-uppercase fs-9">{{ $inv->status }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

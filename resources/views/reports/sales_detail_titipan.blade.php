@extends('layouts.app')

@section('title', 'Laporan Penjualan Detail & Titipan')
@section('page_title', 'Laporan Penjualan Detail & Rekap Titipan')

@section('content')
<div class="row g-4 mb-5">
    <div class="col-md-3">
        <div class="card card-flush shadow-sm h-100"><div class="card-body p-4">
            <div class="text-muted fs-8 fw-semibold">Nominal Penjualan (Harga Dasar)</div>
            <div class="fs-3 fw-bolder text-gray-900 mt-1">Rp {{ number_format($totalBaseNominal, 0, ',', '.') }}</div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card card-flush shadow-sm h-100"><div class="card-body p-4">
            <div class="text-muted fs-8 fw-semibold">Total Biaya Titipan</div>
            <div class="fs-3 fw-bolder text-primary mt-1">Rp {{ number_format($totalTitipan, 0, ',', '.') }}</div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card card-flush shadow-sm h-100"><div class="card-body p-4">
            <div class="text-muted fs-8 fw-semibold">Grand Total (Penjualan + Titipan)</div>
            <div class="fs-3 fw-bolder text-success mt-1">Rp {{ number_format($totalSubtotal, 0, ',', '.') }}</div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card card-flush shadow-sm h-100"><div class="card-body p-4">
            <div class="text-muted fs-8 fw-semibold">Total Qty Terjual</div>
            <div class="fs-3 fw-bolder text-gray-900 mt-1">{{ number_format($totalQty, 2, ',', '.') }} <span class="fs-7 text-muted">Kg/Unit</span></div>
        </div></div>
    </div>
</div>

<div class="card card-flush shadow-sm">
    <div class="card-header py-4 flex-wrap gap-2">
        <div class="card-title d-flex align-items-center gap-3">
            <span class="symbol symbol-35px symbol-circle bg-light-primary text-primary d-inline-flex align-items-center justify-content-center">
                <i class="ki-outline ki-chart-line-up fs-4 text-primary"></i>
            </span>
            <div class="d-flex flex-column">
                <h4 class="fw-bold text-gray-900 m-0">Rincian Penjualan Detail &amp; Titipan</h4>
                <span class="text-muted fs-8 fw-semibold">Periode {{ \Carbon\Carbon::parse($startDate)->format('d/m/Y') }} s/d {{ \Carbon\Carbon::parse($endDate)->format('d/m/Y') }}</span>
            </div>
        </div>
        <div class="card-toolbar">
            <a href="{{ route('sales.reports.detail-titipan.print', request()->query()) }}" target="_blank" class="btn btn-sm btn-primary fw-bold">
                <i class="ki-outline ki-printer fs-5 me-1"></i> Cetak Laporan
            </a>
        </div>
    </div>

    <div class="card-body">
        <form method="GET" action="{{ route('sales.reports.detail-titipan') }}" class="row g-3 mb-5 p-4 rounded-3 bg-light border border-gray-200 align-items-end">
            <div class="col-md-2">
                <label class="form-label">Dari Tanggal</label>
                <input type="date" name="start_date" class="form-control form-control-sm" value="{{ $startDate }}" />
            </div>
            <div class="col-md-2">
                <label class="form-label">Sampai Tanggal</label>
                <input type="date" name="end_date" class="form-control form-control-sm" value="{{ $endDate }}" />
            </div>
            <div class="col-md-3">
                <label class="form-label">Pelanggan</label>
                <select name="customer_id" class="form-select form-select-sm" data-control="select2">
                    <option value="">Semua Pelanggan</option>
                    @foreach($customers as $c)
                        <option value="{{ $c->id }}" {{ $customerId == $c->id ? 'selected' : '' }}>{{ $c->code }} - {{ $c->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Status Faktur</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">Aktif (Non-Batal)</option>
                    <option value="unpaid" {{ $status === 'unpaid' ? 'selected' : '' }}>Belum Lunas</option>
                    <option value="partial" {{ $status === 'partial' ? 'selected' : '' }}>Sebagian</option>
                    <option value="paid" {{ $status === 'paid' ? 'selected' : '' }}>Lunas</option>
                    <option value="cancelled" {{ $status === 'cancelled' ? 'selected' : '' }}>Dibatalkan</option>
                </select>
            </div>
            <div class="col-md-3 d-flex align-items-center justify-content-between gap-2">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="only_titipan" value="1" id="onlyTitipanCheck" {{ $onlyTitipan ? 'checked' : '' }} />
                    <label class="form-check-label fs-8 fw-semibold" for="onlyTitipanCheck">Hanya yang ada Titipan</label>
                </div>
                <button type="submit" class="btn btn-sm btn-primary fw-bold">Filter</button>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-row-dashed table-row-gray-200 align-middle fs-7 dataTable">
                <thead>
                    <tr>
                        <th>Tgl Faktur</th>
                        <th>No. Faktur</th>
                        <th>Pelanggan</th>
                        <th>Barang</th>
                        <th class="text-end">Qty</th>
                        <th class="text-center">Koli</th>
                        <th class="text-end">Harga Dasar</th>
                        <th class="text-end">Titipan/Kg</th>
                        <th class="text-end">Nominal Jual</th>
                        <th class="text-end">Total Titipan</th>
                        <th class="text-end">Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $row)
                        @php
                            $qty = (float) $row->quantity;
                            $baseNominal = round($qty * (float) $row->unit_price, 2);
                            $titipanAmt = round($qty * (float) ($row->titipan ?? 0), 2);
                        @endphp
                        <tr>
                            <td class="text-nowrap">{{ $row->invoice?->invoice_date?->format('d/m/Y') }}</td>
                            <td class="fw-bold text-primary text-nowrap">{{ $row->invoice?->invoice_number }}</td>
                            <td>{{ $row->invoice?->customer?->name ?: '-' }}</td>
                            <td>
                                <div class="fw-bold text-gray-900">{{ $row->item?->name ?: '-' }}</div>
                                <div class="text-muted fs-8">{{ $row->item?->code }}</div>
                            </td>
                            <td class="text-end">{{ number_format($qty, 2, ',', '.') }} {{ $row->item?->unit?->symbol }}</td>
                            <td class="text-center">{{ $row->koli ?: '-' }}</td>
                            <td class="text-end">Rp {{ number_format((float) $row->unit_price, 0, ',', '.') }}</td>
                            <td class="text-end text-primary fw-semibold">Rp {{ number_format((float) ($row->titipan ?? 0), 0, ',', '.') }}</td>
                            <td class="text-end">Rp {{ number_format($baseNominal, 0, ',', '.') }}</td>
                            <td class="text-end text-primary fw-bold">Rp {{ number_format($titipanAmt, 0, ',', '.') }}</td>
                            <td class="text-end fw-bolder text-gray-900">Rp {{ number_format((float) $row->subtotal, 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

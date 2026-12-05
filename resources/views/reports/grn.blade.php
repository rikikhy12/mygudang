@extends('layouts.app')

@section('title', 'Laporan Penerimaan Barang (GRN)')
@section('page_title', 'Laporan Penerimaan Barang Gudang (GRN)')

@section('content')
<div class="row g-4 mb-5">
    <div class="col-md-4">
        <div class="card card-flush shadow-sm h-100"><div class="card-body p-4">
            <div class="text-muted fs-8 fw-semibold">Jumlah Dokumen GRN</div>
            <div class="fs-3 fw-bolder text-gray-900 mt-1">{{ $receipts->count() }} <span class="fs-7 text-muted">Dokumen</span></div>
        </div></div>
    </div>
    <div class="col-md-4">
        <div class="card card-flush shadow-sm h-100"><div class="card-body p-4">
            <div class="text-muted fs-8 fw-semibold">Total Qty Diterima</div>
            <div class="fs-3 fw-bolder text-primary mt-1">{{ number_format($totalQty, 2, ',', '.') }} <span class="fs-7 text-muted">Kg/Unit</span></div>
        </div></div>
    </div>
    <div class="col-md-4">
        <div class="card card-flush shadow-sm h-100"><div class="card-body p-4">
            <div class="text-muted fs-8 fw-semibold">Total Nilai Penerimaan</div>
            <div class="fs-3 fw-bolder text-success mt-1">Rp {{ number_format($totalValue, 0, ',', '.') }}</div>
        </div></div>
    </div>
</div>

<div class="card card-flush shadow-sm">
    <div class="card-header py-4 flex-wrap gap-2">
        <div class="card-title d-flex align-items-center gap-3">
            <span class="symbol symbol-35px symbol-circle bg-light-primary text-primary d-inline-flex align-items-center justify-content-center">
                <i class="ki-outline ki-delivery-3 fs-4 text-primary"></i>
            </span>
            <div class="d-flex flex-column">
                <h4 class="fw-bold text-gray-900 m-0">Laporan Penerimaan Barang (GRN)</h4>
                <span class="text-muted fs-8 fw-semibold">Periode {{ \Carbon\Carbon::parse($startDate)->format('d/m/Y') }} s/d {{ \Carbon\Carbon::parse($endDate)->format('d/m/Y') }}</span>
            </div>
        </div>
        <div class="card-toolbar">
            <a href="{{ route('procurement.reports.grn.print', request()->query()) }}" target="_blank" class="btn btn-sm btn-primary fw-bold">
                <i class="ki-outline ki-printer fs-5 me-1"></i> Cetak Laporan
            </a>
        </div>
    </div>

    <div class="card-body">
        <form method="GET" action="{{ route('procurement.reports.grn') }}" class="row g-3 mb-5 p-4 rounded-3 bg-light border border-gray-200 align-items-end">
            <div class="col-md-2">
                <label class="form-label">Dari Tanggal</label>
                <input type="date" name="start_date" class="form-control form-control-sm" value="{{ $startDate }}" />
            </div>
            <div class="col-md-2">
                <label class="form-label">Sampai Tanggal</label>
                <input type="date" name="end_date" class="form-control form-control-sm" value="{{ $endDate }}" />
            </div>
            <div class="col-md-3">
                <label class="form-label">Supplier</label>
                <select name="supplier_id" class="form-select form-select-sm" data-control="select2">
                    <option value="">Semua Supplier</option>
                    @foreach($suppliers as $s)
                        <option value="{{ $s->id }}" {{ $supplierId == $s->id ? 'selected' : '' }}>{{ $s->code }} - {{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Gudang Penerima</label>
                <select name="warehouse_id" class="form-select form-select-sm">
                    <option value="">Semua Gudang</option>
                    @foreach($warehouses as $w)
                        <option value="{{ $w->id }}" {{ $warehouseId == $w->id ? 'selected' : '' }}>{{ $w->code }} - {{ $w->name }}</option>
                    @endforeach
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
                        <th>Tgl Terima</th>
                        <th>No. GRN</th>
                        <th>No. SJ Supplier</th>
                        <th>Supplier</th>
                        <th>Gudang</th>
                        <th>Barang</th>
                        <th class="text-end">Qty</th>
                        <th class="text-center">Koli</th>
                        <th class="text-end">Harga Beli</th>
                        <th class="text-end">Total Nilai</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($receipts as $grn)
                        @foreach($grn->items as $it)
                            @php
                                $lineVal = round((float) $it->quantity * (float) $it->unit_cost, 2);
                            @endphp
                            <tr>
                                <td class="text-nowrap">{{ $grn->receipt_date?->format('d/m/Y') }}</td>
                                <td class="fw-bold text-primary text-nowrap">{{ $grn->grn_number }}</td>
                                <td>{{ $grn->delivery_note_number ?: '-' }}</td>
                                <td>{{ $grn->supplier?->name ?: '-' }}</td>
                                <td>{{ $grn->warehouse?->name ?: '-' }}</td>
                                <td>
                                    <div class="fw-bold text-gray-900">{{ $it->item?->name ?: '-' }}</div>
                                    <div class="text-muted fs-8">{{ $it->item?->code }}</div>
                                </td>
                                <td class="text-end">{{ number_format((float) $it->quantity, 2, ',', '.') }} {{ $it->item?->unit?->symbol }}</td>
                                <td class="text-center">{{ $it->koli ?: '-' }}</td>
                                <td class="text-end">Rp {{ number_format((float) $it->unit_cost, 0, ',', '.') }}</td>
                                <td class="text-end fw-bold">Rp {{ number_format($lineVal, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

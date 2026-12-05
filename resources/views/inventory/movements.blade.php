@extends('layouts.app')

@section('title', 'Mutasi Kartu Stok')
@section('page_title', 'Laporan Mutasi Kartu Stok Persediaan (Ascending)')

@section('content')
<div class="row g-4 mb-4">
    <div class="col-md-4">
        <div class="card card-flush shadow-sm h-100"><div class="card-body p-4">
            <div class="text-muted fs-8 fw-semibold">Total Qty Masuk (In)</div>
            <div class="fs-3 fw-bolder text-success mt-1">+{{ number_format($totalInQty, 2, ',', '.') }}</div>
        </div></div>
    </div>
    <div class="col-md-4">
        <div class="card card-flush shadow-sm h-100"><div class="card-body p-4">
            <div class="text-muted fs-8 fw-semibold">Total Qty Keluar (Out)</div>
            <div class="fs-3 fw-bolder text-danger mt-1">-{{ number_format($totalOutQty, 2, ',', '.') }}</div>
        </div></div>
    </div>
    <div class="col-md-4">
        <div class="card card-flush shadow-sm h-100"><div class="card-body p-4">
            <div class="text-muted fs-8 fw-semibold">Selisih Mutasi (Net)</div>
            <div class="fs-3 fw-bolder text-primary mt-1">{{ number_format($totalInQty - $totalOutQty, 2, ',', '.') }} <span class="fs-7 text-muted">({{ $ledgers->count() }} baris)</span></div>
        </div></div>
    </div>
</div>

<div class="card card-flush shadow-sm">
    <div class="card-header py-4 flex-wrap gap-2">
        <div class="card-title d-flex align-items-center gap-3">
            <span class="symbol symbol-35px symbol-circle bg-light-primary text-primary d-inline-flex align-items-center justify-content-center">
                <i class="ki-outline ki-notepad fs-4 text-primary"></i>
            </span>
            <div class="d-flex flex-column">
                <h4 class="fw-bold text-gray-900 m-0">Buku Kartu Stok Persediaan (Stock Ledger)</h4>
                <span class="text-muted fs-8 fw-semibold">Urutan kronologis ascending (Terlama &rarr; Terbaru) dengan rincian Masuk, Keluar, dan Saldo Berjalan</span>
            </div>
        </div>
    </div>

    <div class="card-body">
        <form method="GET" action="{{ route('inventory.movements') }}" class="row g-3 mb-5 p-3 rounded-3 bg-light border align-items-end">
            <div class="col-md-3">
                <label class="form-label">Barang</label>
                <select name="item_id" class="form-select form-select-sm" data-control="select2">
                    <option value="">-- Semua Barang --</option>
                    @foreach($items as $i)
                        <option value="{{ $i->id }}" {{ $itemId == $i->id ? 'selected' : '' }}>{{ $i->code }} - {{ $i->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Gudang</label>
                <select name="warehouse_id" class="form-select form-select-sm">
                    <option value="">-- Semua Gudang --</option>
                    @foreach($warehouses as $w)
                        <option value="{{ $w->id }}" {{ $warehouseId == $w->id ? 'selected' : '' }}>{{ $w->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Dari Tanggal</label>
                <input type="date" name="start_date" class="form-control form-control-sm" value="{{ $startDate }}" />
            </div>
            <div class="col-md-2">
                <label class="form-label">Sampai Tanggal</label>
                <input type="date" name="end_date" class="form-control form-control-sm" value="{{ $endDate }}" />
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary fw-bold flex-grow-1">Filter</button>
                @if($itemId || $warehouseId || $startDate || $endDate)
                    <a href="{{ route('inventory.movements') }}" class="btn btn-sm btn-light-danger fw-bold">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-row-dashed table-row-gray-200 align-middle fs-7 dataTable">
                <thead>
                    <tr>
                        <th class="text-center">No</th>
                        <th>Tanggal</th>
                        <th>Kode &amp; Barang</th>
                        <th>Gudang</th>
                        <th>Tipe &amp; Referensi</th>
                        <th class="text-end">Masuk (In)</th>
                        <th class="text-end">Keluar (Out)</th>
                        <th class="text-end">Saldo Berjalan</th>
                        <th class="text-end">HPP &amp; Nilai</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($ledgers as $idx => $l)
                    <tr>
                        <td class="text-center text-muted">{{ $idx + 1 }}</td>
                        <td class="text-nowrap">{{ $l->transaction_date?->format('d/m/Y') }}</td>
                        <td>
                            <div class="fw-bold text-gray-900">{{ $l->item?->name ?: '-' }}</div>
                            <div class="fs-8 text-muted"><code>{{ $l->item?->code }}</code></div>
                        </td>
                        <td>{{ $l->warehouse?->name ?: '-' }}</td>
                        <td>
                            <span class="badge badge-light-primary fs-9">{{ $l->reference_type }}</span>
                            <div class="fs-8 fw-semibold text-gray-800">{{ $l->reference_no ?: '-' }}</div>
                        </td>
                        <td class="text-end">
                            @if($l->type === 'in')
                                <div class="text-success fw-bolder">+{{ number_format((float) $l->quantity, 2, ',', '.') }} {{ $l->item?->unit?->symbol }}</div>
                                @if((float) $l->koli > 0)
                                    <span class="badge badge-light-success fs-9">+{{ fmod(round((float) $l->koli, 2), 1.0) === 0.0 ? number_format((float) $l->koli, 0, ',', '.') : rtrim(rtrim(number_format((float) $l->koli, 2, ',', '.'), '0'), ',') }} Bal/Koli</span>
                                @endif
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                        <td class="text-end">
                            @if($l->type === 'out')
                                <div class="text-danger fw-bolder">-{{ number_format((float) $l->quantity, 2, ',', '.') }} {{ $l->item?->unit?->symbol }}</div>
                                @if((float) $l->koli > 0)
                                    <span class="badge badge-light-danger fs-9">-{{ fmod(round((float) $l->koli, 2), 1.0) === 0.0 ? number_format((float) $l->koli, 0, ',', '.') : rtrim(rtrim(number_format((float) $l->koli, 2, ',', '.'), '0'), ',') }} Bal/Koli</span>
                                @endif
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="text-gray-900 fw-bolder">{{ number_format((float) $l->running_stock, 2, ',', '.') }} {{ $l->item?->unit?->symbol }}</div>
                            <div class="fs-9 text-primary fw-semibold">{{ fmod(round((float) $l->running_koli, 2), 1.0) === 0.0 ? number_format((float) $l->running_koli, 0, ',', '.') : rtrim(rtrim(number_format((float) $l->running_koli, 2, ',', '.'), '0'), ',') }} Bal/Koli</div>
                        </td>
                        <td class="text-end text-nowrap">
                            <div>Rp {{ number_format((float) $l->unit_cost, 0, ',', '.') }}</div>
                            <div class="text-muted fs-9">Tot: Rp {{ number_format((float) $l->total_cost, 0, ',', '.') }}</div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

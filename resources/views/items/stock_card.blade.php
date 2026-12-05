@extends('layouts.app')

@section('title', 'Kartu Stok - ' . $item->name)
@section('page_title', 'Kartu Riwayat Mutasi Stok (Ascending)')

@section('content')
<div class="d-flex flex-column gap-4">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
        <a href="{{ route('items.index') }}" class="btn btn-light btn-sm fw-semibold">
            <i class="ki-outline ki-arrow-left fs-5 me-1"></i> Kembali ke Katalog Barang
        </a>
        <div class="d-flex gap-2">
            @foreach($warehouseBreakdown as $wb)
                <span class="badge badge-light-primary fs-8 px-3 py-2">
                    {{ $wb['warehouse']->name }}: {{ number_format($wb['stock'], 2, ',', '.') }} {{ $item->unit?->symbol }}
                    @if($wb['koli'] != 0)
                        ({{ number_format($wb['koli'], 2, ',', '.') }} Koli)
                    @endif
                </span>
            @endforeach
        </div>
    </div>

    <!-- Header Item & Breakdown KPIs -->
    <div class="row g-4">
        <div class="col-md-3">
            <div class="card card-flush shadow-sm h-100"><div class="card-body p-4">
                <div class="text-muted fs-8 fw-semibold">Saldo Awal Periode</div>
                <div class="fs-3 fw-bolder text-gray-900 mt-1">{{ number_format($openingStock, 2, ',', '.') }} <span class="fs-7 text-muted">{{ $item->unit?->symbol }}</span></div>
                <div class="text-muted fs-8">{{ number_format($openingKoli, 2, ',', '.') }} Koli</div>
            </div></div>
        </div>
        <div class="col-md-3">
            <div class="card card-flush shadow-sm h-100"><div class="card-body p-4">
                <div class="text-muted fs-8 fw-semibold">Total Masuk (In)</div>
                <div class="fs-3 fw-bolder text-success mt-1">+{{ number_format($totalInQty, 2, ',', '.') }} <span class="fs-7">{{ $item->unit?->symbol }}</span></div>
                <div class="text-success fs-8">+{{ number_format($totalInKoli, 2, ',', '.') }} Koli</div>
            </div></div>
        </div>
        <div class="col-md-3">
            <div class="card card-flush shadow-sm h-100"><div class="card-body p-4">
                <div class="text-muted fs-8 fw-semibold">Total Keluar (Out)</div>
                <div class="fs-3 fw-bolder text-danger mt-1">-{{ number_format($totalOutQty, 2, ',', '.') }} <span class="fs-7">{{ $item->unit?->symbol }}</span></div>
                <div class="text-danger fs-8">-{{ number_format($totalOutKoli, 2, ',', '.') }} Koli</div>
            </div></div>
        </div>
        <div class="col-md-3">
            <div class="card card-flush shadow-sm h-100 border-primary"><div class="card-body p-4">
                <div class="text-primary fs-8 fw-bold">Saldo Akhir (Berjalan)</div>
                <div class="fs-3 fw-bolder text-primary mt-1">{{ number_format($runningStock, 2, ',', '.') }} <span class="fs-7">{{ $item->unit?->symbol }}</span></div>
                <div class="text-primary fs-8">{{ rtrim(rtrim(number_format((float) $runningKoli, 2, ',', '.'), '0'), ',') }} Bal/Koli</div>
            </div></div>
        </div>
    </div>

    <!-- Breakdown Ledger Table (Ascending Chronological) -->
    <div class="card card-flush shadow-sm">
        <div class="card-header py-4 flex-wrap gap-2">
            <div class="card-title d-flex align-items-center gap-3">
                <span class="symbol symbol-35px symbol-circle bg-light-primary text-primary d-inline-flex align-items-center justify-content-center">
                    <i class="ki-outline ki-notepad fs-4 text-primary"></i>
                </span>
                <div class="d-flex flex-column">
                    <h4 class="fw-bold text-gray-900 m-0">{{ $item->code }} &mdash; {{ $item->name }}</h4>
                    <span class="text-muted fs-8 fw-semibold">
                        Kategori: {{ $item->category?->name ?: '-' }} | Satuan: {{ $item->unit?->symbol ?: 'Kg' }} | Urutan Kronologis Ascending (Terlama &rarr; Terbaru)
                    </span>
                </div>
            </div>
        </div>

        <div class="card-body">
            <form method="GET" action="{{ route('items.stock-card', $item->id) }}" class="row g-3 mb-5 p-3 rounded-3 bg-light border align-items-end">
                <div class="col-md-3">
                    <label class="form-label">Gudang</label>
                    <select name="warehouse_id" class="form-select form-select-sm">
                        <option value="">Semua Gudang</option>
                        @foreach($warehouses as $w)
                            <option value="{{ $w->id }}" {{ $warehouseId == $w->id ? 'selected' : '' }}>{{ $w->code }} - {{ $w->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Dari Tanggal</label>
                    <input type="date" name="start_date" class="form-control form-control-sm" value="{{ $startDate }}" />
                </div>
                <div class="col-md-3">
                    <label class="form-label">Sampai Tanggal</label>
                    <input type="date" name="end_date" class="form-control form-control-sm" value="{{ $endDate }}" />
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-primary fw-bold flex-grow-1">Filter</button>
                    @if($warehouseId || $startDate || $endDate)
                        <a href="{{ route('items.stock-card', $item->id) }}" class="btn btn-sm btn-light-danger fw-bold">Reset</a>
                    @endif
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-row-dashed table-row-gray-200 align-middle fs-7 no-datatable">
                    <thead>
                        <tr>
                            <th class="text-center" style="width: 45px;">No</th>
                            <th>Tanggal</th>
                            <th>No. Referensi</th>
                            <th>Tipe Dokumen</th>
                            <th>Gudang</th>
                            <th class="text-end">Masuk (Qty / Koli)</th>
                            <th class="text-end">Keluar (Qty / Koli)</th>
                            <th class="text-end">Saldo Berjalan</th>
                            <th class="text-end">HPP &amp; Nilai</th>
                            <th>Catatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @if($startDate)
                            <tr class="bg-light">
                                <td class="text-center">-</td>
                                <td colspan="4" class="fw-bold text-gray-800">SALDO AWAL SEBELUM {{ \Carbon\Carbon::parse($startDate)->format('d/m/Y') }}</td>
                                <td class="text-end">-</td>
                                <td class="text-end">-</td>
                                <td class="text-end fw-bolder text-primary">
                                    {{ number_format($openingStock, 2, ',', '.') }} {{ $item->unit?->symbol }}
                                    <div class="fs-9 text-muted">{{ number_format($openingKoli, 2, ',', '.') }} Koli</div>
                                </td>
                                <td colspan="2"></td>
                            </tr>
                        @endif

                        @forelse($ledgers as $idx => $ledger)
                            <tr>
                                <td class="text-center text-muted">{{ $idx + 1 }}</td>
                                <td class="text-nowrap">{{ $ledger->transaction_date?->format('d/m/Y') }}</td>
                                <td class="fw-bold text-gray-900 text-nowrap">{{ $ledger->reference_no ?: '-' }}</td>
                                <td><span class="badge badge-light-primary fs-9">{{ $ledger->reference_type }}</span></td>
                                <td>{{ $ledger->warehouse?->name ?: '-' }}</td>
                                <td class="text-end">
                                    @if($ledger->type === 'in')
                                        <div class="text-success fw-bolder">+{{ number_format((float) $ledger->quantity, 2, ',', '.') }} {{ $item->unit?->symbol }}</div>
                                        @if((float) $ledger->koli > 0)
                                            <span class="badge badge-light-success fs-9">+{{ rtrim(rtrim(number_format((float) $ledger->koli, 2, ',', '.'), '0'), ',') }} Bal/Koli</span>
                                        @endif
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    @if($ledger->type === 'out')
                                        <div class="text-danger fw-bolder">-{{ number_format((float) $ledger->quantity, 2, ',', '.') }} {{ $item->unit?->symbol }}</div>
                                        @if((float) $ledger->koli > 0)
                                            <span class="badge badge-light-danger fs-9">-{{ rtrim(rtrim(number_format((float) $ledger->koli, 2, ',', '.'), '0'), ',') }} Bal/Koli</span>
                                        @endif
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <div class="fw-bolder text-gray-900">{{ number_format((float) $ledger->running_stock, 2, ',', '.') }} {{ $item->unit?->symbol }}</div>
                                    <div class="fs-9 text-primary fw-semibold">{{ rtrim(rtrim(number_format((float) $ledger->running_koli, 2, ',', '.'), '0'), ',') }} Bal/Koli</div>
                                </td>
                                <td class="text-end text-nowrap">
                                    <div>Rp {{ number_format((float) $ledger->unit_cost, 0, ',', '.') }}</div>
                                    <div class="text-muted fs-9">Tot: Rp {{ number_format((float) $ledger->total_cost, 0, ',', '.') }}</div>
                                </td>
                                <td class="text-muted fs-8">{{ $ledger->notes ?: '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="text-center py-5 text-muted">Belum ada catatan mutasi stok pada periode/gudang ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

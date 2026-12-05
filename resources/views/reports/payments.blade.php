@extends('layouts.app')

@section('title', 'Laporan Pembayaran')
@section('page_title', 'Laporan Pembayaran Kas Masuk & Kas Keluar')

@section('content')
<div class="row g-4 mb-5">
    <div class="col-md-3">
        <div class="card card-flush shadow-sm h-100"><div class="card-body p-4">
            <div class="text-muted fs-8 fw-semibold">Total Kas Masuk (Penerimaan)</div>
            <div class="fs-3 fw-bolder text-success mt-1">Rp {{ number_format($totalCashIn, 0, ',', '.') }}</div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card card-flush shadow-sm h-100"><div class="card-body p-4">
            <div class="text-muted fs-8 fw-semibold">Total Kas Keluar (Pembayaran)</div>
            <div class="fs-3 fw-bolder text-danger mt-1">Rp {{ number_format($totalCashOut, 0, ',', '.') }}</div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card card-flush shadow-sm h-100"><div class="card-body p-4">
            <div class="text-muted fs-8 fw-semibold">Total Transfer Internal</div>
            <div class="fs-3 fw-bolder text-info mt-1">Rp {{ number_format($totalTransfer, 0, ',', '.') }}</div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card card-flush shadow-sm h-100"><div class="card-body p-4">
            <div class="text-muted fs-8 fw-semibold">Arus Kas Bersih (Net)</div>
            <div class="fs-3 fw-bolder {{ $netCashFlow >= 0 ? 'text-primary' : 'text-danger' }} mt-1">Rp {{ number_format($netCashFlow, 0, ',', '.') }}</div>
        </div></div>
    </div>
</div>

<div class="card card-flush shadow-sm">
    <div class="card-header py-4 flex-wrap gap-2">
        <div class="card-title d-flex align-items-center gap-3">
            <span class="symbol symbol-35px symbol-circle bg-light-primary text-primary d-inline-flex align-items-center justify-content-center">
                <i class="ki-outline ki-wallet fs-4 text-primary"></i>
            </span>
            <div class="d-flex flex-column">
                <h4 class="fw-bold text-gray-900 m-0">Laporan Pembayaran &amp; Mutasi Kas</h4>
                <span class="text-muted fs-8 fw-semibold">Periode {{ \Carbon\Carbon::parse($startDate)->format('d/m/Y') }} s/d {{ \Carbon\Carbon::parse($endDate)->format('d/m/Y') }}</span>
            </div>
        </div>
        <div class="card-toolbar">
            <a href="{{ route('finance.reports.payments.print', request()->query()) }}" target="_blank" class="btn btn-sm btn-primary fw-bold">
                <i class="ki-outline ki-printer fs-5 me-1"></i> Cetak Laporan
            </a>
        </div>
    </div>

    <div class="card-body">
        <form method="GET" action="{{ route('finance.reports.payments') }}" class="row g-3 mb-5 p-4 rounded-3 bg-light border border-gray-200 align-items-end">
            <div class="col-md-2">
                <label class="form-label">Dari Tanggal</label>
                <input type="date" name="start_date" class="form-control form-control-sm" value="{{ $startDate }}" />
            </div>
            <div class="col-md-2">
                <label class="form-label">Sampai Tanggal</label>
                <input type="date" name="end_date" class="form-control form-control-sm" value="{{ $endDate }}" />
            </div>
            <div class="col-md-2">
                <label class="form-label">Jenis Transaksi</label>
                <select name="type" class="form-select form-select-sm">
                    <option value="">Semua Jenis</option>
                    <option value="cash_in" {{ $type === 'cash_in' ? 'selected' : '' }}>Kas Masuk</option>
                    <option value="cash_out" {{ $type === 'cash_out' ? 'selected' : '' }}>Kas Keluar</option>
                    <option value="transfer" {{ $type === 'transfer' ? 'selected' : '' }}>Transfer</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Akun Kas / Bank</label>
                <select name="account_id" class="form-select form-select-sm">
                    <option value="">Semua Akun</option>
                    @foreach($accounts as $acc)
                        <option value="{{ $acc->id }}" {{ $accountId == $acc->id ? 'selected' : '' }}>{{ $acc->code }} - {{ $acc->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Rekanan</label>
                <select name="contact_id" class="form-select form-select-sm" data-control="select2">
                    <option value="">Semua Rekanan</option>
                    @foreach($contacts as $ct)
                        <option value="{{ $ct->id }}" {{ $contactId == $ct->id ? 'selected' : '' }}>{{ $ct->name }}</option>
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
                        <th>Tanggal</th>
                        <th>No. Voucher</th>
                        <th>Jenis</th>
                        <th>Akun Kas/Bank</th>
                        <th>Rekanan</th>
                        <th>Keterangan</th>
                        <th class="text-end">Nominal</th>
                        <th class="text-end no-sort">Cetak</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($transactions as $trx)
                        <tr>
                            <td class="text-nowrap">{{ $trx->transaction_date?->format('d/m/Y') }}</td>
                            <td class="fw-bold text-primary text-nowrap">{{ $trx->transaction_number }}</td>
                            <td>
                                @if($trx->type === 'cash_in')
                                    <span class="badge badge-light-success fs-9">Kas Masuk</span>
                                @elseif($trx->type === 'cash_out')
                                    <span class="badge badge-light-danger fs-9">Kas Keluar</span>
                                @else
                                    <span class="badge badge-light-info fs-9">Transfer</span>
                                @endif
                            </td>
                            <td>{{ $trx->account?->code }} - {{ $trx->account?->name }}</td>
                            <td>{{ $trx->contact?->name ?: '-' }}</td>
                            <td>{{ $trx->description ?: '-' }}</td>
                            <td class="text-end fw-bold">Rp {{ number_format((float) $trx->total_amount, 0, ',', '.') }}</td>
                            <td class="text-end">
                                <a href="{{ route('finance.print', $trx->id) }}" target="_blank" class="btn btn-xs btn-light-primary">
                                    <i class="ki-outline ki-printer fs-6"></i>
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

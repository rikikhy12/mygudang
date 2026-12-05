@extends('layouts.app')

@section('title', 'Faktur Penjualan (AR)')
@section('page_title', 'Faktur Penjualan & Piutang (Accounts Receivable)')

@section('content')
<div class="card card-flush shadow-sm">
    <div class="card-header bg-white py-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="card-title d-flex align-items-center gap-3">
            <span class="symbol symbol-35px symbol-circle bg-light-primary text-primary d-inline-flex align-items-center justify-content-center">
                <i class="ki-outline ki-cheque fs-4 text-primary"></i>
            </span>
            <div class="d-flex flex-column">
                <h4 class="fw-bold text-gray-900 m-0">Faktur Penjualan &amp; Piutang Usaha (AR)</h4>
                <span class="text-muted fs-8 fw-semibold">Penagihan faktur ke pelanggan, pelunasan kas/bank, dan monitoring umur piutang</span>
            </div>
        </div>
        <div class="card-toolbar">
            @if(auth()->user()?->hasPermission('create_sales_invoices'))
                <a href="{{ route('sales.invoices.create') }}" class="btn btn-primary btn-sm fw-bold">
                    <i class="bi bi-plus-circle me-1"></i> Buat Faktur Penjualan Baru
                </a>
            @endif
        </div>
    </div>

    <div class="card-body pt-0">
        <div class="table-responsive">
            <table class="table table-row-dashed table-row-gray-200 align-middle gs-4 gy-3 fs-7 dataTable no-footer table">
                <thead>
                    <tr class="fw-bold text-muted text-uppercase fs-8 bg-light text-nowrap">
                        <th>No. Faktur</th>
                        <th>Pelanggan (Customer)</th>
                        <th>Tgl Faktur</th>
                        <th>Jatuh Tempo</th>
                        <th>Grand Total</th>
                        <th>Sisa Piutang</th>
                        <th>Status</th>
                        <th class="text-end min-w-140px no-sort">Aksi</th>
                    </tr>
                </thead>
                <tbody class="fw-semibold text-gray-600">
                    @forelse($invoices as $inv)
                    <tr>
                        <td>
                            <a href="{{ route('sales.invoices.show', $inv->id) }}" class="text-gray-800 fw-bold text-hover-primary">
                                {{ $inv->invoice_number }}
                            </a>
                        </td>
                        <td><span class="text-gray-800 fw-semibold">{{ $inv->customer->name }}</span></td>
                        <td>{{ $inv->invoice_date->format('d/m/Y') }}</td>
                        <td>
                            <span class="{{ $inv->due_date < now() && ! in_array($inv->status, ['paid', 'cancelled'], true) ? 'text-danger fw-bold' : '' }}">
                                {{ $inv->due_date->format('d/m/Y') }}
                            </span>
                        </td>
                        <td><span class="text-gray-900 fw-bolder">Rp {{ number_format($inv->grand_total, 0, ',', '.') }}</span></td>
                        <td>
                            <span class="fw-bolder {{ $inv->remaining_balance > 0 ? 'text-primary' : 'text-success' }}">
                                Rp {{ number_format($inv->remaining_balance, 0, ',', '.') }}
                            </span>
                        </td>
                        <td>
                            @if($inv->status == 'cancelled')
                                <span class="badge badge-light-dark fw-bold">Dibatalkan</span>
                            @elseif($inv->status == 'paid')
                                <span class="badge badge-light-success fw-bold">Paid (Lunas)</span>
                            @elseif($inv->status == 'partial')
                                <span class="badge badge-light-warning fw-bold">Partial</span>
                            @else
                                <span class="badge badge-light-danger fw-bold">Unpaid</span>
                            @endif
                        </td>
                        <td class="text-end pe-3">
                            <div class="dropdown">
                                <button class="btn btn-sm btn-light btn-active-light-primary dropdown-toggle py-1 px-3 fs-8" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                    Aksi
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end shadow-sm fs-7">
                                    <li>
                                        <a class="dropdown-item py-2" href="{{ route('sales.invoices.show', $inv->id) }}">
                                            <i class="bi bi-eye text-info me-2"></i> Lihat Faktur
                                        </a>
                                    </li>
                                    @if(! in_array($inv->status, ['paid', 'cancelled'], true) && auth()->user()?->hasPermission('edit_sales_invoices'))
                                    <li>
                                        <a class="dropdown-item py-2 text-primary" href="{{ route('sales.invoices.edit', $inv->id) }}">
                                            <i class="bi bi-pencil-square text-primary me-2"></i> Edit Faktur
                                        </a>
                                    </li>
                                    @endif
                                    @if($inv->status !== 'cancelled' && $inv->remaining_balance > 0 && auth()->user()?->hasPermission('create_finance_cash_in'))
                                    <li>
                                        <a class="dropdown-item py-2 text-success" href="{{ route('finance.cash-in.create', ['sales_invoice_id' => $inv->id]) }}">
                                            <i class="bi bi-cash-stack text-success me-2"></i> Terima Pembayaran
                                        </a>
                                    </li>
                                    @endif
                                    @if($inv->status !== 'cancelled' && ($inv->pos_shift_id !== null || (float) $inv->paid_amount <= 0) && (auth()->user()?->hasPermission('edit_sales_invoices') || auth()->user()?->hasPermission('delete_sales_invoices')))
                                    <li><hr class="dropdown-divider my-1"></li>
                                    <li>
                                        <form method="POST" action="{{ route('sales.invoices.cancel', $inv->id) }}" onsubmit="return confirm('Yakin ingin membatalkan faktur {{ $inv->invoice_number }}? Stok dan jurnal pembalik akan diproses otomatis.');">
                                            @csrf
                                            <button type="submit" class="dropdown-item py-2 text-danger">
                                                <i class="bi bi-x-circle text-danger me-2"></i> Batalkan Faktur
                                            </button>
                                        </form>
                                    </li>
                                    @endif
                                </ul>
                            </div>
                        </td>
                    </tr>
                    @empty
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

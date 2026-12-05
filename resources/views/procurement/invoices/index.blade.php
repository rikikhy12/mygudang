@extends('layouts.app')

@section('title', 'Tagihan Pembelian (AP)')
@section('page_title', 'Faktur Tagihan Pemasok (Accounts Payable)')

@section('content')
<div class="card card-flush shadow-sm">
    <div class="card-header bg-white py-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="card-title d-flex align-items-center gap-3">
            <span class="symbol symbol-35px symbol-circle bg-light-primary text-primary d-inline-flex align-items-center justify-content-center">
                <i class="ki-outline ki-bill fs-4 text-primary"></i>
            </span>
            <div class="d-flex flex-column">
                <h4 class="fw-bold text-gray-900 m-0">Faktur Tagihan Pemasok &amp; Hutang (AP)</h4>
                <span class="text-muted fs-8 fw-semibold">Pencatatan invoice vendor, pembayaran kas/bank, dan pemantauan jatuh tempo hutang</span>
            </div>
        </div>
        <div class="card-toolbar">
            @if(auth()->user()?->hasPermission('create_procurement_invoices'))
                <a href="{{ route('procurement.invoices.create') }}" class="btn btn-primary btn-sm fw-bold">
                    <i class="bi bi-plus-circle me-1"></i> Catat Tagihan Baru
                </a>
            @endif
        </div>
    </div>

    <div class="card-body pt-0">
        <div class="table-responsive">
            <table class="table table-row-dashed table-row-gray-200 align-middle gs-4 gy-3 fs-7 dataTable no-footer table">
                <thead>
                    <tr class="fw-bold text-muted text-uppercase fs-8 bg-light text-nowrap">
                        <th>No. Tagihan ERP</th>
                        <th>No. Faktur Supplier</th>
                        <th>Supplier</th>
                        <th>Tgl Tagihan</th>
                        <th>Jatuh Tempo</th>
                        <th>Grand Total</th>
                        <th>Sisa Hutang</th>
                        <th>Status</th>
                        <th class="text-end min-w-140px no-sort">Aksi</th>
                    </tr>
                </thead>
                <tbody class="fw-semibold text-gray-600">
                    @forelse($invoices as $inv)
                    <tr>
                        <td>
                            <a href="{{ route('procurement.invoices.show', $inv->id) }}" class="text-gray-800 fw-bold text-hover-primary">
                                {{ $inv->invoice_number }}
                            </a>
                        </td>
                        <td>{{ $inv->supplier_invoice_number ?: '-' }}</td>
                        <td><span class="text-gray-800 fw-semibold">{{ $inv->supplier->name }}</span></td>
                        <td>{{ $inv->invoice_date->format('d/m/Y') }}</td>
                        <td>
                            <span class="{{ $inv->isConfirmed() && $inv->status !== 'paid' && $inv->due_date < now() ? 'text-danger fw-bold' : '' }}">
                                {{ $inv->due_date->format('d/m/Y') }}
                            </span>
                        </td>
                        <td><span class="text-gray-900 fw-bolder">Rp {{ number_format($inv->grand_total, 0, ',', '.') }}</span></td>
                        <td>
                            <span class="fw-bolder {{ $inv->remaining_balance > 0 && $inv->status !== 'cancelled' ? 'text-danger' : 'text-success' }}">
                                Rp {{ number_format($inv->remaining_balance, 0, ',', '.') }}
                            </span>
                        </td>
                        <td>
                            @if($inv->status === 'draft')
                                <span class="badge badge-light-secondary fw-bold">Draft (Belum Konfirmasi Hutang)</span>
                            @elseif($inv->status === 'cancelled')
                                <span class="badge badge-light-dark fw-bold">Dibatalkan</span>
                            @elseif($inv->status === 'paid')
                                <span class="badge badge-light-success fw-bold">Paid (Lunas)</span>
                            @elseif($inv->status === 'partial')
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
                                        <a class="dropdown-item py-2" href="{{ route('procurement.invoices.show', $inv->id) }}">
                                            <i class="bi bi-eye text-info me-2"></i> Lihat Detail Faktur
                                        </a>
                                    </li>
                                    @if($inv->status === 'draft' && auth()->user()?->hasPermission('edit_procurement_invoices'))
                                    <li>
                                        <form method="POST" action="{{ route('procurement.invoices.confirm', $inv->id) }}">
                                            @csrf
                                            <button type="submit" class="dropdown-item py-2 text-success">
                                                <i class="bi bi-check2-circle text-success me-2"></i> Konfirmasi Faktur &amp; Catat Hutang
                                            </button>
                                        </form>
                                    </li>
                                    @endif
                                    @if(!in_array($inv->status, ['paid', 'cancelled'], true) && auth()->user()?->hasPermission('edit_procurement_invoices'))
                                    <li>
                                        <a class="dropdown-item py-2 text-primary" href="{{ route('procurement.invoices.edit', $inv->id) }}">
                                            <i class="bi bi-pencil-square text-primary me-2"></i> Edit Faktur Tagihan
                                        </a>
                                    </li>
                                    @endif
                                    @if($inv->isConfirmed() && $inv->remaining_balance > 0 && auth()->user()?->hasPermission('create_finance_cash_out'))
                                    <li>
                                        <a class="dropdown-item py-2 text-danger" href="{{ route('finance.cash-out.create', ['purchase_invoice_id' => $inv->id]) }}">
                                            <i class="bi bi-cash-stack text-danger me-2"></i> Bayar Kas Keluar
                                        </a>
                                    </li>
                                    @endif
                                    @if(! in_array($inv->status, ['paid', 'cancelled'], true) && (float) $inv->paid_amount <= 0 && (auth()->user()?->hasPermission('edit_procurement_invoices') || auth()->user()?->hasPermission('delete_procurement_invoices')))
                                    <li><hr class="dropdown-divider my-1"></li>
                                    <li>
                                        <form method="POST" action="{{ route('procurement.invoices.cancel', $inv->id) }}" onsubmit="return confirm('Yakin ingin membatalkan faktur pembelian {{ $inv->invoice_number }}? Stok langsung dan jurnal pembalik akan diproses otomatis.');">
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

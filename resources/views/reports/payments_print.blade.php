@extends('layouts.print')

@section('title', 'Cetak Laporan Pembayaran')
@section('toolbar_title', 'Laporan Pembayaran Kas Masuk & Kas Keluar')
@section('doc_title', 'LAPORAN PEMBAYARAN & MUTASI KAS')
@section('doc_number', \Carbon\Carbon::parse($startDate)->format('d/m/Y') . ' s/d ' . \Carbon\Carbon::parse($endDate)->format('d/m/Y'))

@section('doc_content')
    <table class="doc-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 30px;">No</th>
                <th>Tanggal</th>
                <th>No. Voucher</th>
                <th>Jenis</th>
                <th>Akun Kas/Bank</th>
                <th>Rekanan</th>
                <th>Keterangan</th>
                <th class="text-right">Nominal (Rp)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($transactions as $idx => $trx)
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>{{ $trx->transaction_date?->format('d/m/Y') }}</td>
                    <td><strong>{{ $trx->transaction_number }}</strong></td>
                    <td>{{ strtoupper(str_replace('_', ' ', $trx->type)) }}</td>
                    <td>{{ $trx->account?->code }} - {{ $trx->account?->name }}</td>
                    <td>{{ $trx->contact?->name ?: '-' }}</td>
                    <td>{{ $trx->description ?: '-' }}</td>
                    <td class="text-right"><strong>{{ number_format((float) $trx->total_amount, 0, ',', '.') }}</strong></td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center">Tidak ada transaksi pembayaran pada periode ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="summary-container">
        <div class="notes-box">
            <strong>Ringkasan Mutasi Pembayaran:</strong>
            <div>Jumlah Transaksi: {{ $transactions->count() }} voucher</div>
        </div>
        <table class="totals-table">
            <tr><td>Total Kas Masuk:</td><td class="text-right">Rp {{ number_format($totalCashIn, 0, ',', '.') }}</td></tr>
            <tr><td>Total Kas Keluar:</td><td class="text-right">Rp {{ number_format($totalCashOut, 0, ',', '.') }}</td></tr>
            <tr><td>Total Transfer:</td><td class="text-right">Rp {{ number_format($totalTransfer, 0, ',', '.') }}</td></tr>
            <tr class="grand-total"><td>ARUS KAS BERSIH:</td><td class="text-right">Rp {{ number_format($netCashFlow, 0, ',', '.') }}</td></tr>
        </table>
    </div>
@endsection

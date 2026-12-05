@extends('layouts.print')

@section('title', 'Cetak Laporan Pembelian')
@section('toolbar_title', 'Laporan Pembelian Supplier (AP)')
@section('doc_title', 'LAPORAN PEMBELIAN')
@section('doc_number', \Carbon\Carbon::parse($startDate)->format('d/m/Y') . ' s/d ' . \Carbon\Carbon::parse($endDate)->format('d/m/Y'))

@section('doc_content')
    <table class="doc-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 30px;">No</th>
                <th>Tanggal</th>
                <th>No. Tagihan</th>
                <th>Supplier</th>
                <th>No. GRN</th>
                <th class="text-right">Subtotal</th>
                <th class="text-right">PPN</th>
                <th class="text-right">Grand Total</th>
                <th class="text-right">Dibayar</th>
                <th class="text-right">Sisa Hutang</th>
                <th class="text-center">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($invoices as $idx => $inv)
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>{{ $inv->invoice_date?->format('d/m/Y') }}</td>
                    <td><strong>{{ $inv->invoice_number }}</strong></td>
                    <td>{{ $inv->supplier?->name ?: '-' }}</td>
                    <td>{{ $inv->goodsReceipt?->grn_number ?: 'Langsung' }}</td>
                    <td class="text-right">{{ number_format((float) $inv->subtotal, 0, ',', '.') }}</td>
                    <td class="text-right">{{ number_format((float) $inv->tax_amount, 0, ',', '.') }}</td>
                    <td class="text-right"><strong>{{ number_format((float) $inv->grand_total, 0, ',', '.') }}</strong></td>
                    <td class="text-right">{{ number_format((float) $inv->paid_amount, 0, ',', '.') }}</td>
                    <td class="text-right"><strong>{{ number_format((float) $inv->remaining_balance, 0, ',', '.') }}</strong></td>
                    <td class="text-center">{{ strtoupper($inv->status) }}</td>
                </tr>
            @empty
                <tr><td colspan="11" class="text-center">Tidak ada data pembelian pada periode ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="summary-container">
        <div class="notes-box">
            <strong>Ringkasan Pembelian:</strong>
            <div>Jumlah Tagihan: {{ $invoices->count() }} dokumen</div>
        </div>
        <table class="totals-table">
            <tr><td>Total Subtotal:</td><td class="text-right">Rp {{ number_format($totalSubtotal, 0, ',', '.') }}</td></tr>
            <tr><td>Total PPN:</td><td class="text-right">Rp {{ number_format($totalTax, 0, ',', '.') }}</td></tr>
            <tr class="grand-total"><td>TOTAL PEMBELIAN:</td><td class="text-right">Rp {{ number_format($totalGrand, 0, ',', '.') }}</td></tr>
            <tr><td>Sudah Dibayar:</td><td class="text-right">Rp {{ number_format($totalPaid, 0, ',', '.') }}</td></tr>
            <tr><td>Sisa Hutang:</td><td class="text-right"><strong>Rp {{ number_format($totalRemaining, 0, ',', '.') }}</strong></td></tr>
        </table>
    </div>
@endsection

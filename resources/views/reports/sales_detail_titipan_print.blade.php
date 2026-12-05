@extends('layouts.print')

@section('title', 'Cetak Laporan Penjualan Detail & Titipan')
@section('toolbar_title', 'Laporan Penjualan Detail & Titipan')
@section('doc_title', 'LAPORAN PENJUALAN DETAIL & TITIPAN')
@section('doc_number', \Carbon\Carbon::parse($startDate)->format('d/m/Y') . ' s/d ' . \Carbon\Carbon::parse($endDate)->format('d/m/Y'))

@section('doc_content')
    <table class="doc-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 30px;">No</th>
                <th>Tanggal</th>
                <th>No. Faktur</th>
                <th>Pelanggan</th>
                <th>Barang</th>
                <th class="text-right">Qty</th>
                <th class="text-center">Koli</th>
                <th class="text-right">Harga</th>
                <th class="text-right">Titipan/Kg</th>
                <th class="text-right">Nominal Jual</th>
                <th class="text-right">Total Titipan</th>
                <th class="text-right">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $idx => $row)
                @php
                    $qty = (float) $row->quantity;
                    $baseNominal = round($qty * (float) $row->unit_price, 2);
                    $titipanAmt = round($qty * (float) ($row->titipan ?? 0), 2);
                @endphp
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>{{ $row->invoice?->invoice_date?->format('d/m/Y') }}</td>
                    <td><strong>{{ $row->invoice?->invoice_number }}</strong></td>
                    <td>{{ $row->invoice?->customer?->name ?: '-' }}</td>
                    <td>{{ $row->item?->name ?: '-' }}</td>
                    <td class="text-right">{{ number_format($qty, 2, ',', '.') }}</td>
                    <td class="text-center">{{ $row->koli ?: '-' }}</td>
                    <td class="text-right">{{ number_format((float) $row->unit_price, 0, ',', '.') }}</td>
                    <td class="text-right">{{ number_format((float) ($row->titipan ?? 0), 0, ',', '.') }}</td>
                    <td class="text-right">{{ number_format($baseNominal, 0, ',', '.') }}</td>
                    <td class="text-right"><strong>{{ number_format($titipanAmt, 0, ',', '.') }}</strong></td>
                    <td class="text-right"><strong>{{ number_format((float) $row->subtotal, 0, ',', '.') }}</strong></td>
                </tr>
            @empty
                <tr><td colspan="12" class="text-center">Tidak ada data penjualan pada periode ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="summary-container">
        <div class="notes-box">
            <strong>Ringkasan Periode:</strong>
            <div>Total Baris Item: {{ $rows->count() }} | Total Qty: {{ number_format($totalQty, 2, ',', '.') }}</div>
            @if($onlyTitipan)
                <div>Filter aktif: Hanya menampilkan baris yang memiliki biaya titipan.</div>
            @endif
        </div>
        <table class="totals-table">
            <tr>
                <td>Total Nominal Penjualan:</td>
                <td class="text-right">Rp {{ number_format($totalBaseNominal, 0, ',', '.') }}</td>
            </tr>
            <tr>
                <td>Total Biaya Titipan:</td>
                <td class="text-right"><strong>Rp {{ number_format($totalTitipan, 0, ',', '.') }}</strong></td>
            </tr>
            <tr class="grand-total">
                <td>GRAND TOTAL:</td>
                <td class="text-right">Rp {{ number_format($totalSubtotal, 0, ',', '.') }}</td>
            </tr>
        </table>
    </div>
@endsection

@extends('layouts.print')

@section('title', 'Cetak Laporan Penerimaan Barang (GRN)')
@section('toolbar_title', 'Laporan Penerimaan Barang (GRN)')
@section('doc_title', 'LAPORAN PENERIMAAN BARANG (GRN)')
@section('doc_number', \Carbon\Carbon::parse($startDate)->format('d/m/Y') . ' s/d ' . \Carbon\Carbon::parse($endDate)->format('d/m/Y'))

@section('doc_content')
    <table class="doc-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 30px;">No</th>
                <th>Tanggal</th>
                <th>No. GRN</th>
                <th>No. SJ</th>
                <th>Supplier</th>
                <th>Gudang</th>
                <th>Barang</th>
                <th class="text-right">Qty</th>
                <th class="text-center">Koli</th>
                <th class="text-right">Harga Beli</th>
                <th class="text-right">Total Nilai</th>
            </tr>
        </thead>
        <tbody>
            @php $no = 1; @endphp
            @forelse($receipts as $grn)
                @foreach($grn->items as $it)
                    @php $lineVal = round((float) $it->quantity * (float) $it->unit_cost, 2); @endphp
                    <tr>
                        <td class="text-center">{{ $no++ }}</td>
                        <td>{{ $grn->receipt_date?->format('d/m/Y') }}</td>
                        <td><strong>{{ $grn->grn_number }}</strong></td>
                        <td>{{ $grn->delivery_note_number ?: '-' }}</td>
                        <td>{{ $grn->supplier?->name ?: '-' }}</td>
                        <td>{{ $grn->warehouse?->name ?: '-' }}</td>
                        <td>{{ $it->item?->name ?: '-' }}</td>
                        <td class="text-right">{{ number_format((float) $it->quantity, 2, ',', '.') }}</td>
                        <td class="text-center">{{ $it->koli ?: '-' }}</td>
                        <td class="text-right">{{ number_format((float) $it->unit_cost, 0, ',', '.') }}</td>
                        <td class="text-right"><strong>{{ number_format($lineVal, 0, ',', '.') }}</strong></td>
                    </tr>
                @endforeach
            @empty
                <tr><td colspan="11" class="text-center">Tidak ada penerimaan barang pada periode ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="summary-container">
        <div class="notes-box">
            <strong>Ringkasan Penerimaan:</strong>
            <div>Jumlah Dokumen GRN: {{ $receipts->count() }} | Total Qty: {{ number_format($totalQty, 2, ',', '.') }}</div>
        </div>
        <table class="totals-table">
            <tr class="grand-total"><td>TOTAL NILAI GRN:</td><td class="text-right">Rp {{ number_format($totalValue, 0, ',', '.') }}</td></tr>
        </table>
    </div>
@endsection

@extends('layouts.app')

@section('title', 'Edit Faktur Tagihan AP')
@section('page_title', 'Formulir Edit Tagihan Pembelian (Accounts Payable)')

@section('content')
<div class="d-flex flex-column gap-4 w-100">
    <div class="d-flex align-items-center justify-content-between">
        <div>
            <h2 class="fs-4 fw-bold text-gray-900 mb-1">Edit Tagihan Supplier: {{ $invoice->invoice_number }}</h2>
            <p class="text-muted fs-7 mb-0">Perbarui kuantitas, harga tagihan, PPN, dan sinkronisasi jurnal hutang usaha</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('procurement.invoices.show', $invoice->id) }}" class="btn btn-sm btn-light-secondary fw-semibold">
                <i class="bi bi-eye me-1"></i> Lihat Faktur
            </a>
            <a href="{{ route('procurement.invoices.index') }}" class="btn btn-sm btn-light-primary fw-semibold">
                <i class="bi bi-arrow-left me-1"></i> Kembali ke Daftar Tagihan
            </a>
        </div>
    </div>

    @if($errors->any())
    <div class="alert alert-danger d-flex align-items-center p-4 mb-0 rounded-3">
        <i class="bi bi-exclamation-triangle-fill fs-2 text-danger me-3"></i>
        <div>
            <h5 class="mb-1 text-danger fw-bold">Gagal Menyimpan Perubahan Tagihan:</h5>
            <ul class="mb-0 ps-3 fs-7">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    </div>
    @endif

    <div class="card shadow-sm border-0">
        <div class="card-header border-bottom py-4 px-6 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div class="card-title d-flex flex-column align-items-start m-0">
                <h3 class="fw-bold text-gray-800 m-0 fs-5 d-flex align-items-center gap-2">
                    <i class="bi bi-pencil-square text-primary fs-3"></i> Edit Tagihan Pembelian: {{ $invoice->invoice_number }}
                </h3>
                <span class="text-muted fs-7 fw-normal mt-1">
                    Perbarui supplier, gudang, nomor faktur pemasok, tanggal jatuh tempo, dan rincian harga beli
                </span>
            </div>
            <div>
                @if($invoice->status === 'draft')
                    <span class="badge badge-light-secondary fw-bold px-3 py-2">Draft (Belum Konfirmasi Hutang)</span>
                @elseif($invoice->status === 'partial')
                    <span class="badge badge-light-warning fw-bold px-3 py-2">Sebagian (Partial)</span>
                @else
                    <span class="badge badge-light-danger fw-bold px-3 py-2">Belum Dibayar (Unpaid)</span>
                @endif
            </div>
        </div>

        <form method="POST" action="{{ route('procurement.invoices.update', $invoice->id) }}" id="invEditForm" data-ajax-preserve="true">
            @csrf
            @method('PUT')
            
            <div class="card-body p-6">
                <!-- Section 1 -->
                <div class="d-flex align-items-center gap-2 mb-4 pb-2 border-bottom">
                    <span class="badge badge-circle badge-primary fs-7 fw-bold">1</span>
                    <h4 class="fs-6 fw-bold text-gray-800 m-0">Informasi Supplier & Parameter Tagihan</h4>
                </div>

                <div class="row g-3 mb-5">
                    <div class="col-md-4">
                        <label class="form-label fs-7 fw-semibold text-gray-700">Nomor Faktur Sistem</label>
                        <input type="text" class="form-control form-control-solid form-control-sm fw-bold" value="{{ $invoice->invoice_number }}" readonly>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fs-7 fw-semibold text-gray-700 required">Supplier / Pemasok</label>
                        <select name="supplier_id" class="form-select form-select-solid form-select-sm" data-control="select2" required>
                            @foreach($suppliers as $s)
                                <option value="{{ $s->id }}" {{ $invoice->supplier_id == $s->id ? 'selected' : '' }}>
                                    {{ $s->code }} - {{ $s->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fs-7 fw-semibold text-gray-700">Nomor Faktur dari Supplier</label>
                        <input type="text" name="supplier_invoice_number" class="form-control form-control-solid form-control-sm" value="{{ $invoice->supplier_invoice_number }}" placeholder="Contoh: INV/SUP/2026/0912">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fs-7 fw-semibold text-gray-700 required">Tanggal Faktur</label>
                        <input type="date" name="invoice_date" class="form-control form-control-solid form-control-sm" value="{{ $invoice->invoice_date->format('Y-m-d') }}" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fs-7 fw-semibold text-gray-700 required">Jatuh Tempo (Due Date)</label>
                        <input type="date" name="due_date" class="form-control form-control-solid form-control-sm" value="{{ $invoice->due_date ? $invoice->due_date->format('Y-m-d') : date('Y-m-d', strtotime('+30 days')) }}" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fs-7 fw-semibold text-gray-700">Pajak PPN (%)</label>
                        <div class="input-group input-group-sm">
                            <input type="number" step="0.1" min="0" max="100" name="tax_rate" id="taxRateInput" class="form-control form-control-solid form-control-sm text-end" value="{{ $invoice->tax_rate ?? ($invoice->subtotal > 0 ? round(($invoice->tax_amount / $invoice->subtotal) * 100, 1) : 0) }}" oninput="recomputeInvoice()">
                            <span class="input-group-text bg-light border-0 text-muted">%</span>
                            <button type="button" class="btn btn-outline-secondary btn-sm px-2" onclick="setTaxRate(0)">0%</button>
                            <button type="button" class="btn btn-outline-primary btn-sm px-2" onclick="setTaxRate(11)">11%</button>
                            <button type="button" class="btn btn-outline-primary btn-sm px-2" onclick="setTaxRate(12)">12%</button>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fs-7 fw-semibold text-gray-700">Nominal Pajak PPN Masukan (Rp)</label>
                        <input type="number" step="0.01" name="tax_amount" id="taxAmountInput" class="form-control form-control-solid form-control-sm text-end" value="{{ $invoice->tax_amount }}" readonly>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fs-7 fw-semibold text-gray-700 {{ empty($invoice->goods_receipt_id) ? 'required' : '' }}">Gudang Penerimaan Stok</label>
                        @if(empty($invoice->goods_receipt_id))
                            <select name="warehouse_id" class="form-select form-select-solid form-select-sm" data-control="select2" required>
                                @foreach($warehouses as $w)
                                    <option value="{{ $w->id }}" {{ old('warehouse_id', $invoice->warehouse_id) == $w->id ? 'selected' : '' }}>
                                        {{ $w->code }} - {{ $w->name }}
                                    </option>
                                @endforeach
                            </select>
                        @else
                            <input type="hidden" name="warehouse_id" value="{{ $invoice->warehouse_id ?? $invoice->goodsReceipt?->warehouse_id }}">
                            <input type="text" class="form-control form-control-solid form-control-sm fw-semibold" value="{{ $invoice->warehouse?->name ?? $invoice->goodsReceipt?->warehouse?->name ?? '-' }}" readonly>
                        @endif
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fs-7 fw-semibold text-gray-700">Catatan / Memo Tagihan</label>
                        <input type="text" name="notes" class="form-control form-control-solid form-control-sm" placeholder="Keterangan tagihan, syarat pembayaran, atau memo..." value="{{ old('notes', $invoice->notes) }}">
                    </div>
                </div>

                <!-- Section 2 -->
                <div class="d-flex align-items-center justify-content-between mb-4 pb-2 border-bottom flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge badge-circle badge-primary fs-7 fw-bold">2</span>
                        <h4 class="fs-6 fw-bold text-gray-800 m-0">
                            Rincian Barang Faktur Tagihan AP
                            @if($invoice->goodsReceipt)
                                <span class="badge badge-light-info fw-semibold fs-8 ms-2">
                                    Dokumen GRN: {{ $invoice->goodsReceipt->grn_number }}
                                </span>
                            @endif
                        </h4>
                    </div>
                    <button type="button" class="btn btn-sm btn-primary fw-bold" onclick="addPurchaseInvoiceRow()">
                        <i class="ki-outline ki-plus fs-5 me-1"></i> Tambah Baris
                    </button>
                </div>

                <div class="table-responsive rounded border mb-4">
                    <table class="table table-row-dashed table-row-gray-200 align-middle gs-4 gy-3 fs-7 mb-0 no-datatable" id="itemsTable">
                        <thead>
                            <tr class="fw-bold text-muted text-uppercase fs-8 bg-light text-nowrap">
                                <th class="ps-4 py-3" style="min-width: 260px;">Pilih Barang / Jasa</th>
                                <th class="text-center" style="width: 140px;">Qty Tagihan</th>
                                <th class="text-center" style="width: 130px;">Koli (Ket)</th>
                                <th class="text-end" style="width: 180px;">Harga Satuan (Rp)</th>
                                <th class="text-end" style="width: 180px;">Subtotal Baris</th>
                                <th class="text-center pe-3" style="width: 60px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="editPurchaseItemsBody" class="text-gray-700 fw-semibold">
                            @foreach($invoice->items as $idx => $invItem)
                            @php
                                $line = round((float) $invItem->quantity * (float) $invItem->unit_price, 2);
                            @endphp
                            <tr class="item-row">
                                <td class="ps-4">
                                    <select name="items[{{ $idx }}][item_id]" class="form-select form-select-solid form-select-sm item-select" onchange="onPurchaseItemChanged(this)" required>
                                        <option value="">-- Pilih Barang / Jasa --</option>
                                        @foreach($items as $it)
                                            <option value="{{ $it->id }}"
                                                data-price="{{ (float) $it->purchase_price }}"
                                                {{ (int) old("items.$idx.item_id", $invItem->item_id) === $it->id ? 'selected' : '' }}>
                                                {{ $it->code }} - {{ $it->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    <input type="number" step="0.01" min="0.01" name="items[{{ $idx }}][quantity]" class="form-control form-control-solid form-control-sm text-center qty-calc" value="{{ old("items.$idx.quantity", $invItem->quantity) }}" required>
                                </td>
                                <td>
                                    <input type="text" name="items[{{ $idx }}][koli]" class="form-control form-control-solid form-control-sm text-center" value="{{ old("items.$idx.koli", $invItem->koli) }}" placeholder="e.g. 2 Bal">
                                </td>
                                <td>
                                    <input type="number" step="0.01" min="0" name="items[{{ $idx }}][unit_price]" class="form-control form-control-solid form-control-sm text-end price-calc" value="{{ old("items.$idx.unit_price", $invItem->unit_price) }}" required>
                                </td>
                                <td>
                                    <input type="text" class="form-control form-control-solid form-control-sm text-end fw-bold line-total" readonly value="Rp {{ number_format($line, 0, ',', '.') }}">
                                </td>
                                <td class="text-center pe-3">
                                    <button type="button" class="btn btn-icon btn-sm btn-light-danger" onclick="removePurchaseInvoiceRow(this)" title="Hapus Baris">
                                        <i class="ki-outline ki-trash fs-5"></i>
                                    </button>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <!-- Section 3 -->
                <div class="d-flex align-items-center gap-2 mb-4 pb-2 border-bottom">
                    <span class="badge badge-circle badge-primary fs-7 fw-bold">3</span>
                    <h4 class="fs-6 fw-bold text-gray-800 m-0">Ringkasan Total Tagihan & Hutang</h4>
                </div>

                <div class="row justify-content-end mb-4">
                    <div class="col-md-5">
                        <div class="bg-light p-4 rounded-3 border border-gray-300">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="text-muted fs-7 fw-semibold">Subtotal Pembelian:</span>
                                <span class="text-gray-900 fw-bold fs-7" id="dispSubtotal">Rp 0</span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="text-muted fs-7 fw-semibold">Pajak PPN (<span id="dispTaxRate">0</span>%):</span>
                                <span class="text-gray-800 fw-bold fs-7" id="dispTaxAmount">Rp 0</span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center pt-2 border-top border-gray-400">
                                <span class="text-gray-900 fw-bolder fs-6">Grand Total Tagihan (AP):</span>
                                <span class="text-primary fw-bolder fs-4" id="dispGrandTotal">Rp 0</span>
                            </div>
                        </div>
                    </div>
                </div>

                @if($invoice->isDraft())
                <div class="alert alert-info d-flex align-items-center p-4 mb-2 rounded-3 fs-7">
                    <i class="bi bi-file-earmark-text fs-2 text-info me-3"></i>
                    <div class="d-flex flex-column text-gray-800">
                        <strong>Status Draft:</strong>
                        <span>Perubahan pada faktur draft belum memengaruhi stok ataupun jurnal Hutang Usaha (2001) hingga faktur dikonfirmasi.</span>
                    </div>
                </div>
                @else
                <div class="alert alert-warning d-flex align-items-center p-4 mb-2 rounded-3 fs-7">
                    <i class="bi bi-info-circle fs-2 text-warning me-3"></i>
                    <div class="d-flex flex-column text-gray-800">
                        <strong>Sinkronisasi Jurnal Akuntansi:</strong>
                        <span>Perubahan tagihan ini akan memperbarui jurnal Hutang Usaha (2001), {{ $invoice->goods_receipt_id ? 'Unbilled GRN (1301)' : 'Persediaan (1201) & stok gudang' }}, dan PPN Masukan (1103 / 2003).</span>
                    </div>
                </div>
                @endif
            </div>

            <div class="card-footer bg-transparent border-top py-3 px-6 d-flex justify-content-end gap-2">
                <a href="{{ route('procurement.invoices.show', $invoice->id) }}" class="btn btn-sm btn-light">Batal</a>
                <button type="submit" class="btn btn-sm btn-primary">
                    <i class="bi bi-save me-1"></i> Simpan Perubahan Tagihan
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('scripts')
<script>
    let purchaseEditRowIdx = {{ $invoice->items->count() }};
    const purchaseItemsOptionsHtml = `@foreach($items as $it)<option value="{{ $it->id }}" data-price="{{ (float) $it->purchase_price }}">{{ addslashes($it->code . ' - ' . $it->name) }}</option>@endforeach`;

    function initPurchaseRowSelect2(selectEl) {
        if (window.$ && $.fn.select2) {
            $(selectEl).select2({ width: '100%', placeholder: '-- Pilih Barang / Jasa --' });
            $(selectEl).off('change.editPurItem').on('change.editPurItem', function () {
                onPurchaseItemChanged(this);
            });
        }
    }

    function onPurchaseItemChanged(selectEl) {
        const opt = selectEl.options[selectEl.selectedIndex];
        const tr = selectEl.closest('tr');
        if (!opt || !tr) return;
        const price = opt.getAttribute('data-price');
        const priceInput = tr.querySelector('.price-calc');
        if (price !== null && priceInput) {
            priceInput.value = price;
        }
        recomputeInvoice();
    }

    function addPurchaseInvoiceRow() {
        const tbody = document.getElementById('editPurchaseItemsBody');
        const idx = purchaseEditRowIdx++;
        const tr = document.createElement('tr');
        tr.className = 'item-row';
        tr.innerHTML = `
            <td class="ps-4">
                <select name="items[${idx}][item_id]" class="form-select form-select-solid form-select-sm item-select" onchange="onPurchaseItemChanged(this)" required>
                    <option value="">-- Pilih Barang / Jasa --</option>
                    ${purchaseItemsOptionsHtml}
                </select>
            </td>
            <td>
                <input type="number" step="0.01" min="0.01" name="items[${idx}][quantity]" class="form-control form-control-solid form-control-sm text-center qty-calc" value="1" required>
            </td>
            <td>
                <input type="text" name="items[${idx}][koli]" class="form-control form-control-solid form-control-sm text-center" value="" placeholder="e.g. 2 Bal">
            </td>
            <td>
                <input type="number" step="0.01" min="0" name="items[${idx}][unit_price]" class="form-control form-control-solid form-control-sm text-end price-calc" value="0" required>
            </td>
            <td>
                <input type="text" class="form-control form-control-solid form-control-sm text-end fw-bold line-total" readonly value="Rp 0">
            </td>
            <td class="text-center pe-3">
                <button type="button" class="btn btn-icon btn-sm btn-light-danger" onclick="removePurchaseInvoiceRow(this)" title="Hapus Baris">
                    <i class="ki-outline ki-trash fs-5"></i>
                </button>
            </td>
        `;
        tbody.appendChild(tr);
        initPurchaseRowSelect2(tr.querySelector('.item-select'));
        recomputeInvoice();
    }

    function removePurchaseInvoiceRow(btn) {
        const tbody = document.getElementById('editPurchaseItemsBody');
        if (tbody.querySelectorAll('tr.item-row').length <= 1) {
            alert('Minimal harus ada 1 baris barang pada tagihan.');
            return;
        }
        btn.closest('tr').remove();
        recomputeInvoice();
    }

    function formatRupiah(num) {
        return 'Rp ' + Number(Math.round(num)).toLocaleString('id-ID');
    }

    function setTaxRate(val) {
        document.getElementById('taxRateInput').value = val;
        recomputeInvoice();
    }

    function recomputeInvoice() {
        let subtotal = 0;
        document.querySelectorAll('tbody tr').forEach(tr => {
            const q = parseFloat(tr.querySelector('.qty-calc')?.value) || 0;
            const p = parseFloat(tr.querySelector('.price-calc')?.value) || 0;
            const line = Math.round(q * p * 100) / 100;
            subtotal += line;
            const totalEl = tr.querySelector('.line-total');
            if (totalEl) totalEl.value = formatRupiah(line);
        });

        const taxRate = parseFloat(document.getElementById('taxRateInput')?.value) || 0;
        const taxAmount = taxRate > 0 ? Math.round(subtotal * (taxRate / 100)) : 0;
        const grandTotal = subtotal + taxAmount;

        const taxAmountInput = document.getElementById('taxAmountInput');
        if (taxAmountInput) taxAmountInput.value = taxAmount;

        const dispSubtotal = document.getElementById('dispSubtotal');
        if (dispSubtotal) dispSubtotal.innerText = formatRupiah(subtotal);

        const dispTaxRate = document.getElementById('dispTaxRate');
        if (dispTaxRate) dispTaxRate.innerText = taxRate;

        const dispTaxAmount = document.getElementById('dispTaxAmount');
        if (dispTaxAmount) dispTaxAmount.innerText = formatRupiah(taxAmount);

        const dispGrandTotal = document.getElementById('dispGrandTotal');
        if (dispGrandTotal) dispGrandTotal.innerText = formatRupiah(grandTotal);
    }

    document.addEventListener('input', function(e) {
        if (e.target.classList.contains('qty-calc') || e.target.classList.contains('price-calc') || e.target.id === 'taxRateInput') {
            recomputeInvoice();
        }
    });

    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('#editPurchaseItemsBody .item-select').forEach(initPurchaseRowSelect2);
        recomputeInvoice();
    });
</script>
@endsection

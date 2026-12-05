<?php

namespace App\Http\Controllers;

use App\Helpers\DocumentNumberHelper;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Contact;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Item;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseRequisition;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\StockLedger;
use App\Models\Warehouse;
use App\Services\InventoryService;
use App\Services\JournalService;
use App\Services\PrintBuilderService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

class ProcurementController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:view_procurement_pr', only: ['prIndex', 'prShow']),
            new Middleware('permission:create_procurement_pr', only: ['prCreate', 'prStore']),
            new Middleware('permission:edit_procurement_pr,approve_procurement', only: ['prApprove', 'prReject', 'prCancel']),
            new Middleware('permission:view_procurement_po', only: ['poIndex', 'poShow']),
            new Middleware('permission:create_procurement_po', only: ['poCreate', 'poStore', 'poDuplicate']),
            new Middleware('permission:edit_procurement_po,delete_procurement_po', only: ['poCancel']),
            new Middleware('permission:delete_procurement_po', only: ['poDestroy']),
            new Middleware('permission:print_procurement_po,view_procurement_po', only: ['poPrint']),
            new Middleware('permission:view_procurement_grn', only: ['grnIndex', 'grnShow']),
            new Middleware('permission:create_procurement_grn', only: ['grnCreate', 'grnStore']),
            new Middleware('permission:edit_procurement_grn,delete_procurement_grn', only: ['grnCancel']),
            new Middleware('permission:print_procurement_grn,view_procurement_grn', only: ['grnPrint']),
            new Middleware('permission:view_procurement_invoices', only: ['invoiceIndex', 'invoiceShow']),
            new Middleware('permission:create_procurement_invoices', only: ['invoiceCreate', 'invoiceStore']),
            new Middleware('permission:edit_procurement_invoices', only: ['invoiceEdit', 'invoiceUpdate', 'invoiceConfirm']),
            new Middleware('permission:edit_procurement_invoices,delete_procurement_invoices', only: ['invoiceCancel']),
            new Middleware('permission:delete_procurement_invoices', only: ['invoiceDestroy']),
            new Middleware('permission:print_procurement_invoices,view_procurement_invoices', only: ['invoicePrint']),
            new Middleware('permission:view_procurement_returns', only: ['returnIndex', 'returnShow']),
            new Middleware('permission:create_procurement_returns', only: ['returnCreate', 'returnStore']),
            new Middleware('permission:print_procurement_returns,view_procurement_returns', only: ['returnPrint']),
        ];
    }

    // ==========================================
    // 1. PURCHASE REQUISITIONS (PR)
    // ==========================================
    public function prIndex()
    {
        $requisitions = PurchaseRequisition::with(['requester', 'approver'])->latest()->get();

        return view('procurement.pr.index', compact('requisitions'));
    }

    public function prCreate()
    {
        $items = Item::with(['category', 'unit'])->where('is_active', true)->get();

        return view('procurement.pr.create', compact('items'));
    }

    public function prStore(Request $request)
    {
        $request->validate([
            'request_date' => ['required', 'date'],
            'required_date' => ['nullable', 'date'],
            'department' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'exists:items,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.koli' => ['nullable', 'string', 'max:255'],
            'items.*.estimated_unit_price' => ['required', 'numeric', 'min:0'],
        ]);

        DB::transaction(function () use ($request) {
            $prNumber = DocumentNumberHelper::next('purchase_requisitions', 'pr_number', 'PR');

            $pr = PurchaseRequisition::create([
                'pr_number' => $prNumber,
                'request_date' => $request->request_date,
                'required_date' => $request->required_date,
                'department' => $request->department,
                'notes' => $request->notes,
                'status' => 'pending_approval',
                'requester_id' => auth()->id(),
            ]);

            foreach ($request->items as $itemData) {
                $pr->items()->create([
                    'item_id' => $itemData['item_id'],
                    'quantity' => $itemData['quantity'],
                    'koli' => $itemData['koli'] ?? null,
                    'estimated_unit_price' => $itemData['estimated_unit_price'],
                    'estimated_total_price' => $itemData['quantity'] * $itemData['estimated_unit_price'],
                    'notes' => $itemData['notes'] ?? null,
                ]);
            }
        });

        return redirect()->route('procurement.pr.index')->with('success', 'Purchase Requisition berhasil diajukan.');
    }

    public function prShow(PurchaseRequisition $pr)
    {
        $pr->load(['requester', 'approver', 'items.item.unit']);

        return view('procurement.pr.show', compact('pr'));
    }

    public function prApprove(PurchaseRequisition $pr)
    {
        $pr->update([
            'status' => 'approved',
            'approved_by_id' => auth()->id(),
        ]);

        return back()->with('success', 'Purchase Requisition berhasil disetujui (Approved).');
    }

    public function prReject(PurchaseRequisition $pr)
    {
        $pr->update([
            'status' => 'rejected',
            'approved_by_id' => auth()->id(),
        ]);

        return back()->with('success', 'Purchase Requisition ditolak.');
    }

    // ==========================================
    // 2. PURCHASE ORDERS (PO)
    // ==========================================
    public function prCancel(PurchaseRequisition $pr): RedirectResponse
    {
        if ($pr->status === 'cancelled') {
            return back()->with('error', 'Purchase Requisition sudah dibatalkan sebelumnya.');
        }

        $hasActivePo = PurchaseOrder::where('purchase_requisition_id', $pr->id)
            ->where('status', '!=', 'cancelled')
            ->exists();
        if ($hasActivePo) {
            return back()->with('error', 'PR terkunci karena sudah diproses menjadi Purchase Order (PO) aktif. Batalkan PO terlebih dahulu.');
        }

        $pr->update(['status' => 'cancelled']);

        return back()->with('success', 'Purchase Requisition '.$pr->pr_number.' berhasil dibatalkan.');
    }

    public function poIndex()
    {
        $orders = PurchaseOrder::with(['supplier', 'creator'])->latest()->get();

        return view('procurement.po.index', compact('orders'));
    }

    public function poCreate(Request $request)
    {
        $suppliers = Contact::suppliers()->where('is_active', true)->get();
        $items = Item::with(['category', 'unit'])->where('is_active', true)->get();
        $approvedPrs = PurchaseRequisition::where('status', 'approved')->get();

        $selectedPr = null;
        if ($request->has('pr_id')) {
            $selectedPr = PurchaseRequisition::with('items.item')->find($request->pr_id);
        }

        return view('procurement.po.create', compact('suppliers', 'items', 'approvedPrs', 'selectedPr'));
    }

    public function poStore(Request $request)
    {
        $request->validate([
            'supplier_id' => ['required', 'exists:contacts,id'],
            'order_date' => ['required', 'date'],
            'expected_date' => ['nullable', 'date'],
            'tax_rate' => ['nullable', 'numeric', 'min:0'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'exists:items,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.koli' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($request) {
            $poNumber = DocumentNumberHelper::next('purchase_orders', 'po_number', 'PO');

            $subtotal = 0;
            foreach ($request->items as $itemData) {
                $subtotal += ($itemData['quantity'] * $itemData['unit_price']);
            }

            $discount = (float) ($request->discount_amount ?? 0);
            $taxRate = (float) ($request->tax_rate ?? 0);
            $taxAmount = round(($subtotal - $discount) * ($taxRate / 100), 2);
            $grandTotal = round($subtotal - $discount + $taxAmount, 2);

            $po = PurchaseOrder::create([
                'po_number' => $poNumber,
                'purchase_requisition_id' => $request->purchase_requisition_id,
                'supplier_id' => $request->supplier_id,
                'order_date' => $request->order_date,
                'expected_date' => $request->expected_date,
                'status' => 'approved', // Auto approved or ready
                'subtotal' => $subtotal,
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmount,
                'discount_amount' => $discount,
                'grand_total' => $grandTotal,
                'notes' => $request->notes,
                'created_by_id' => auth()->id(),
            ]);

            foreach ($request->items as $itemData) {
                PurchaseOrderItem::create([
                    'purchase_order_id' => $po->id,
                    'item_id' => $itemData['item_id'],
                    'quantity' => $itemData['quantity'],
                    'koli' => $itemData['koli'] ?? null,
                    'received_quantity' => 0,
                    'unit_price' => $itemData['unit_price'],
                    'subtotal' => $itemData['quantity'] * $itemData['unit_price'],
                    'notes' => $itemData['notes'] ?? null,
                ]);
            }

            if ($request->purchase_requisition_id) {
                PurchaseRequisition::where('id', $request->purchase_requisition_id)->update(['status' => 'completed']);
            }
        });

        return redirect()->route('procurement.po.index')->with('success', 'Purchase Order berhasil dibuat.');
    }

    public function poShow(PurchaseOrder $po)
    {
        $po->load(['supplier', 'creator', 'items.item.unit', 'goodsReceipts', 'invoices']);

        return view('procurement.po.show', compact('po'));
    }

    public function poDuplicate(PurchaseOrder $po)
    {
        $newPoNumber = DocumentNumberHelper::next('purchase_orders', 'po_number', 'PO');

        $newPo = $po->replicate([
            'status',
            'created_at',
            'updated_at',
        ]);
        $newPo->po_number = $newPoNumber;
        $newPo->status = 'draft';
        $newPo->order_date = date('Y-m-d');
        $newPo->notes = ($po->notes ? $po->notes.' ' : '').'(Salinan dari '.$po->po_number.')';
        $newPo->save();

        foreach ($po->items as $item) {
            $newPo->items()->create([
                'item_id' => $item->item_id,
                'quantity' => $item->quantity,
                'received_quantity' => 0,
                'unit_price' => $item->unit_price,
                'subtotal' => $item->subtotal,
                'notes' => $item->notes,
            ]);
        }

        return redirect()->route('procurement.po.show', $newPo->id)->with('success', "Purchase Order {$po->po_number} berhasil disalin menjadi {$newPo->po_number}.");
    }

    public function poCancel(PurchaseOrder $po): RedirectResponse
    {
        if ($po->status === 'cancelled') {
            return back()->with('error', 'Purchase Order sudah dibatalkan sebelumnya.');
        }

        $hasActiveGrn = GoodsReceipt::where('purchase_order_id', $po->id)
            ->where('status', '!=', 'cancelled')
            ->exists();
        if ($hasActiveGrn) {
            return back()->with('error', 'PO terkunci karena sudah memiliki Penerimaan Barang (GRN) aktif. Batalkan GRN terlebih dahulu.');
        }

        $hasActivePi = PurchaseInvoice::where('purchase_order_id', $po->id)
            ->where('status', '!=', 'cancelled')
            ->exists();
        if ($hasActivePi) {
            return back()->with('error', 'PO terkunci karena sudah memiliki Tagihan Supplier (AP) aktif. Batalkan Tagihan terlebih dahulu.');
        }

        $po->update(['status' => 'cancelled']);

        return back()->with('success', 'Purchase Order '.$po->po_number.' berhasil dibatalkan.');
    }

    public function poDestroy(PurchaseOrder $po)
    {
        if ($po->goodsReceipts()->exists() || $po->invoices()->exists()) {
            return back()->with('error', 'Purchase Order tidak dapat dihapus karena sudah memiliki Penerimaan GRN atau Faktur Tagihan AP terkait.');
        }

        $po->items()->delete();
        $po->delete();

        return redirect()->route('procurement.po.index')->with('success', 'Purchase Order berhasil dihapus.');
    }

    // ==========================================
    // 3. GOODS RECEIPT NOTE (GRN / Penerimaan Barang)
    // ==========================================
    public function grnIndex(): View
    {
        $receipts = GoodsReceipt::with(['purchaseOrder', 'supplier', 'warehouse', 'receivedBy', 'journal', 'invoices'])->latest()->get();

        return view('procurement.grn.index', compact('receipts'));
    }

    public function grnCreate(Request $request)
    {
        $warehouses = Warehouse::where('is_active', true)->get();
        $suppliers = Contact::suppliers()->where('is_active', true)->get();
        $items = Item::with(['category', 'unit'])->where('is_active', true)->get();
        $openOrders = PurchaseOrder::with(['supplier', 'items.item'])
            ->whereIn('status', ['approved', 'partial_received'])
            ->get();

        $selectedPo = null;
        if ($request->filled('po_id')) {
            $selectedPo = PurchaseOrder::with(['supplier', 'items.item.unit'])->find($request->po_id);
        }

        return view('procurement.grn.create', compact('warehouses', 'suppliers', 'items', 'openOrders', 'selectedPo'));
    }

    public function grnStore(Request $request, InventoryService $inventoryService, JournalService $journalService)
    {
        $request->validate([
            'purchase_order_id' => ['nullable', 'exists:purchase_orders,id'],
            'supplier_id' => ['required_without:purchase_order_id', 'nullable', 'exists:contacts,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'receipt_date' => ['required', 'date'],
            'delivery_note_number' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'exists:items,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.koli' => [$this->koliValidationRule()],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
        ]);

        $po = $request->filled('purchase_order_id')
            ? PurchaseOrder::with(['supplier', 'items'])->find($request->purchase_order_id)
            : null;

        $supplierId = $po ? $po->supplier_id : $request->supplier_id;
        $supplier = Contact::find($supplierId);

        DB::transaction(function () use ($request, $po, $supplierId, $supplier, $inventoryService, $journalService) {
            $grnNumber = DocumentNumberHelper::next('goods_receipts', 'grn_number', 'GRN');

            $grn = GoodsReceipt::create([
                'grn_number' => $grnNumber,
                'purchase_order_id' => $po ? $po->id : null,
                'supplier_id' => $supplierId,
                'warehouse_id' => $request->warehouse_id,
                'receipt_date' => $request->receipt_date,
                'delivery_note_number' => $request->delivery_note_number,
                'status' => 'posted',
                'received_by_id' => auth()->id(),
                'notes' => $request->notes,
            ]);

            $totalReceivedCost = 0;
            $categoryDebits = []; // [inventory_account_id => total_amount]

            foreach ($request->items as $itemData) {
                $item = Item::with('category')->findOrFail($itemData['item_id']);
                $poItem = null;
                if ($po) {
                    $poItem = PurchaseOrderItem::where('purchase_order_id', $po->id)
                        ->where('item_id', $item->id)
                        ->first();
                }

                $unitCost = $poItem
                    ? (float) $poItem->unit_price
                    : (array_key_exists('unit_cost', $itemData) && $itemData['unit_cost'] !== null && $itemData['unit_cost'] !== ''
                        ? (float) $itemData['unit_cost']
                        : (float) $item->purchase_price);

                $receivedQty = (float) $itemData['quantity'];
                $totalCost = round($receivedQty * $unitCost, 2);
                $koli = $itemData['koli'] ?? ($poItem ? $poItem->koli : null);

                GoodsReceiptItem::create([
                    'goods_receipt_id' => $grn->id,
                    'purchase_order_item_id' => $poItem ? $poItem->id : null,
                    'item_id' => $item->id,
                    'quantity' => $receivedQty,
                    'koli' => $koli,
                    'unit_cost' => $unitCost,
                    'total_cost' => $totalCost,
                ]);

                // Update PO received quantity if from PO
                if ($poItem) {
                    $poItem->increment('received_quantity', $receivedQty);
                }

                // If physical item, update stock ledger & recalculate Moving Average HPP
                if ($item->isPhysical()) {
                    $oldStock = (float) $item->current_stock;
                    $oldCost = (float) $item->purchase_price;
                    $newQty = $receivedQty;
                    $newCost = (float) $unitCost;

                    // Moving Average formula
                    if ($oldStock <= 0) {
                        $avgCost = $newCost;
                    } else {
                        $avgCost = (($oldStock * $oldCost) + ($newQty * $newCost)) / ($oldStock + $newQty);
                    }

                    $movementNotes = $po
                        ? 'Penerimaan Barang PO '.$po->po_number
                        : 'Penerimaan Barang Langsung (Direct GRN)';

                    $inventoryService->recordStockMovement(
                        $item->id,
                        $request->warehouse_id,
                        'GRN',
                        $grn->id,
                        $grn->grn_number,
                        'in',
                        $receivedQty,
                        $unitCost,
                        $movementNotes,
                        $request->receipt_date,
                        $koli
                    );

                    // Update Item HPP with moving average
                    if ($avgCost > 0) {
                        $item->update(['purchase_price' => round($avgCost, 2)]);
                    }

                    // Accounting Category GL Mapping
                    $invAccount = $item->getEffectiveInventoryAccountId() ?: ChartOfAccount::where('code', '1201')->first()?->id;
                    if ($invAccount) {
                        $categoryDebits[$invAccount] = ($categoryDebits[$invAccount] ?? 0) + $totalCost;
                    }
                    $totalReceivedCost += $totalCost;
                }
            }

            // Check if PO is completely received (only if from PO)
            if ($po) {
                $allReceived = true;
                foreach ($po->items as $pItem) {
                    if ($pItem->received_quantity < $pItem->quantity) {
                        $allReceived = false;
                        break;
                    }
                }
                $po->update(['status' => $allReceived ? 'received' : 'partial_received']);
            }

            // Auto-Journal: Debit Inventory Accounts vs Credit Unbilled GRN (1301)
            if ($totalReceivedCost > 0) {
                $unbilledAccount = $this->resolveUnbilledGrnAccount();
                $journalEntries = [];

                foreach ($categoryDebits as $accId => $amount) {
                    $journalEntries[] = [
                        'account_id' => $accId,
                        'type' => 'debit',
                        'amount' => $amount,
                        'memo' => 'Penerimaan Persediaan '.$grn->grn_number,
                    ];
                }

                $journalEntries[] = [
                    'account_id' => $unbilledAccount->id,
                    'type' => 'credit',
                    'amount' => $totalReceivedCost,
                    'memo' => 'Penerimaan Barang Belum Ditagih (Unbilled GRN) '.$grn->grn_number,
                ];

                $journalMemo = 'Jurnal Penerimaan Barang '.$grn->grn_number.' dari '.($supplier ? $supplier->name : ($po ? $po->supplier->name : 'Supplier'));

                $journal = $journalService->createJournal(
                    'GRN',
                    $grn->id,
                    $grn->grn_number,
                    $journalMemo,
                    $journalEntries,
                    $request->receipt_date,
                    auth()->id()
                );

                $grn->update(['journal_id' => $journal->id]);
            }
        });

        return redirect()->route('procurement.grn.index')->with('success', 'Penerimaan barang berhasil diposting, stok bertambah, dan jurnal terbentuk otomatis.');
    }

    public function grnShow(GoodsReceipt $grn): View
    {
        $grn->load(['purchaseOrder', 'supplier', 'warehouse', 'receivedBy', 'items.item.unit', 'journal.entries.account', 'invoices']);

        return view('procurement.grn.show', compact('grn'));
    }

    // ==========================================
    // 4. PURCHASE INVOICE (Tagihan Pembelian AP)
    // ==========================================
    public function invoiceIndex(): View
    {
        $invoices = PurchaseInvoice::with(['supplier', 'purchaseOrder', 'goodsReceipt', 'warehouse', 'journal', 'confirmedBy'])->latest()->get();

        return view('procurement.invoices.index', compact('invoices'));
    }

    public function invoiceCreate(Request $request): View
    {
        $suppliers = Contact::suppliers()->where('is_active', true)->get();
        $warehouses = Warehouse::where('is_active', true)->get();
        $items = Item::where('is_active', true)->with(['unit', 'category'])->get();
        $unbilledGrns = GoodsReceipt::with(['purchaseOrder.items', 'supplier', 'items.item'])
            ->whereDoesntHave('invoices', function ($query): void {
                $query->where('status', '!=', 'cancelled');
            })
            ->where('status', 'posted')
            ->get();

        $selectedGrn = null;
        if ($request->has('grn_id') && $request->grn_id) {
            $selectedGrn = GoodsReceipt::with(['purchaseOrder.items', 'supplier', 'warehouse', 'items.item.unit'])->find($request->grn_id);
        }

        return view('procurement.invoices.create', compact('suppliers', 'warehouses', 'items', 'unbilledGrns', 'selectedGrn'));
    }

    public function invoiceStore(Request $request, InventoryService $inventoryService, JournalService $journalService): RedirectResponse|JsonResponse
    {
        $request->validate([
            'purchase_order_id' => ['nullable', 'exists:purchase_orders,id'],
            'goods_receipt_id' => ['nullable', 'exists:goods_receipts,id'],
            'supplier_id' => ['required', 'exists:contacts,id'],
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['required', 'date'],
            'supplier_invoice_number' => ['nullable', 'string'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tax_amount' => ['nullable', 'numeric', 'min:0'],
            'save_action' => ['nullable', 'in:draft,confirm'],
            'status' => ['nullable', 'in:draft,unpaid'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'exists:items,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.koli' => [$this->koliValidationRule()],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ]);

        $saveAction = $request->input('save_action');
        $isDraft = $saveAction !== null
            ? $saveAction === 'draft'
            : $request->input('status') === 'draft';

        $invoice = DB::transaction(function () use ($request, $isDraft, $inventoryService, $journalService): PurchaseInvoice {
            $grn = null;
            if ($request->filled('goods_receipt_id')) {
                $grn = GoodsReceipt::lockForUpdate()->findOrFail($request->goods_receipt_id);
                $hasActiveInvoice = PurchaseInvoice::where('goods_receipt_id', $grn->id)
                    ->where('status', '!=', 'cancelled')
                    ->lockForUpdate()
                    ->exists();

                if ($hasActiveInvoice) {
                    throw ValidationException::withMessages([
                        'goods_receipt_id' => 'Dokumen GRN ini sudah memiliki faktur tagihan aktif.',
                    ]);
                }
            }

            $invoiceNumber = DocumentNumberHelper::next('purchase_invoices', 'invoice_number', 'PINV');

            $subtotal = 0.0;
            foreach ($request->items as $itemData) {
                $qty = (float) $itemData['quantity'];
                $price = (float) $itemData['unit_price'];
                $subtotal += round($qty * $price, 2);
            }
            $subtotal = round($subtotal, 2);

            $taxRate = (float) ($request->tax_rate ?? 0);
            $taxAmount = $taxRate > 0 ? round($subtotal * ($taxRate / 100), 2) : round((float) ($request->tax_amount ?? 0), 2);
            $grandTotal = round($subtotal + $taxAmount, 2);

            $warehouseId = $request->warehouse_id
                ? (int) $request->warehouse_id
                : ($grn?->warehouse_id ?: Warehouse::where('is_active', true)->value('id'));

            $invoice = PurchaseInvoice::create([
                'invoice_number' => $invoiceNumber,
                'supplier_invoice_number' => $request->supplier_invoice_number,
                'purchase_order_id' => $request->purchase_order_id ?: $grn?->purchase_order_id,
                'goods_receipt_id' => $request->goods_receipt_id ?: null,
                'warehouse_id' => $warehouseId,
                'supplier_id' => $request->supplier_id,
                'invoice_date' => $request->invoice_date,
                'due_date' => $request->due_date,
                'subtotal' => $subtotal,
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmount,
                'grand_total' => $grandTotal,
                'paid_amount' => 0,
                'status' => 'draft',
                'confirmed_at' => null,
                'confirmed_by_id' => null,
                'journal_id' => null,
                'created_by_id' => auth()->id(),
                'notes' => $request->notes,
            ]);

            foreach ($request->items as $itemData) {
                $qty = (float) $itemData['quantity'];
                $price = (float) $itemData['unit_price'];
                $line = round($qty * $price, 2);

                PurchaseInvoiceItem::create([
                    'purchase_invoice_id' => $invoice->id,
                    'item_id' => $itemData['item_id'],
                    'quantity' => $qty,
                    'koli' => $itemData['koli'] ?? null,
                    'unit_price' => $price,
                    'subtotal' => $line,
                ]);
            }

            if (! $isDraft) {
                $this->confirmPurchaseInvoice($invoice, $warehouseId, $inventoryService, $journalService);
            }

            return $invoice;
        });

        if ($isDraft) {
            $draftMessage = 'Draft faktur pembelian berhasil disimpan. Konfirmasi faktur untuk mencatat Hutang Usaha (AP).';
            if ($request->expectsJson()) {
                session()->flash('success', $draftMessage);

                return response()->json([
                    'success' => true,
                    'message' => $draftMessage,
                    'redirect' => route('procurement.invoices.show', $invoice->id),
                ]);
            }

            return redirect()
                ->route('procurement.invoices.show', $invoice->id)
                ->with('success', $draftMessage);
        }

        $confirmedMessage = 'Tagihan Supplier (AP) berhasil dicatat dan diposting.';
        if ($request->expectsJson()) {
            session()->flash('success', $confirmedMessage);

            return response()->json([
                'success' => true,
                'message' => $confirmedMessage,
                'redirect' => route('procurement.invoices.index'),
            ]);
        }

        return redirect()->route('procurement.invoices.index')->with('success', $confirmedMessage);
    }

    /**
     * Confirm a draft purchase invoice, posting direct stock movements (if no GRN) and Accounts Payable (2001) journal.
     */
    public function invoiceConfirm(
        Request $request,
        PurchaseInvoice $invoice,
        InventoryService $inventoryService,
        JournalService $journalService
    ): RedirectResponse {
        if ($invoice->status !== 'draft') {
            return back()->with('error', 'Faktur pembelian sudah dikonfirmasi atau tidak berstatus draft.');
        }

        $confirmed = DB::transaction(function () use ($request, $invoice, $inventoryService, $journalService): bool {
            $lockedInvoice = PurchaseInvoice::lockForUpdate()->findOrFail($invoice->id);
            if ($lockedInvoice->status !== 'draft') {
                return false;
            }

            if ($lockedInvoice->goods_receipt_id) {
                $otherActive = PurchaseInvoice::where('goods_receipt_id', $lockedInvoice->goods_receipt_id)
                    ->where('id', '!=', $lockedInvoice->id)
                    ->where('status', '!=', 'cancelled')
                    ->lockForUpdate()
                    ->exists();

                if ($otherActive) {
                    throw ValidationException::withMessages([
                        'goods_receipt_id' => 'Dokumen GRN ini sudah memiliki faktur tagihan aktif lainnya.',
                    ]);
                }
            }

            $warehouseId = $request->filled('warehouse_id')
                ? (int) $request->input('warehouse_id')
                : ($lockedInvoice->warehouse_id ?: ($lockedInvoice->goodsReceipt?->warehouse_id ?: Warehouse::where('is_active', true)->value('id')));

            $this->confirmPurchaseInvoice($lockedInvoice, $warehouseId, $inventoryService, $journalService);

            return true;
        });

        if (! $confirmed) {
            return back()->with('error', 'Faktur pembelian sudah dikonfirmasi atau tidak berstatus draft.');
        }

        return redirect()
            ->route('procurement.invoices.show', $invoice->id)
            ->with('success', 'Faktur pembelian berhasil dikonfirmasi dan Hutang Usaha (AP) telah dicatat.');
    }

    public function invoiceShow(PurchaseInvoice $invoice): View
    {
        $invoice->load(['supplier', 'purchaseOrder', 'goodsReceipt', 'warehouse', 'confirmedBy', 'items.item.unit', 'journal.entries.account']);

        return view('procurement.invoices.show', compact('invoice'));
    }

    public function invoiceEdit(PurchaseInvoice $invoice): View|RedirectResponse
    {
        if (in_array($invoice->status, ['paid', 'cancelled'], true)) {
            return back()->with('error', 'Tagihan yang sudah lunas atau dibatalkan tidak dapat diedit.');
        }

        $suppliers = Contact::suppliers()->where('is_active', true)->orderBy('name')->get();
        $warehouses = Warehouse::where('is_active', true)->orderBy('name')->get();
        $items = Item::with(['category', 'unit'])->where('is_active', true)->orderBy('name')->get();
        $invoice->load(['supplier', 'warehouse', 'purchaseOrder', 'goodsReceipt', 'items.item.unit']);

        return view('procurement.invoices.edit', compact('invoice', 'suppliers', 'warehouses', 'items'));
    }

    public function invoiceUpdate(
        Request $request,
        PurchaseInvoice $invoice,
        InventoryService $inventoryService,
        JournalService $journalService
    ): RedirectResponse|JsonResponse {
        if (in_array($invoice->status, ['paid', 'cancelled'], true)) {
            return back()->with('error', 'Tagihan yang sudah lunas atau dibatalkan tidak dapat diedit.');
        }

        $request->validate([
            'supplier_id' => ['required', 'exists:contacts,id'],
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['required', 'date'],
            'supplier_invoice_number' => ['nullable', 'string'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tax_amount' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'exists:items,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.koli' => [$this->koliValidationRule()],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ]);

        DB::transaction(function () use ($request, $invoice, $inventoryService, $journalService): void {
            $lockedInvoice = PurchaseInvoice::with(['goodsReceipt', 'journal'])->lockForUpdate()->findOrFail($invoice->id);
            if (in_array($lockedInvoice->status, ['paid', 'cancelled'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Tagihan yang sudah lunas atau dibatalkan tidak dapat diedit.',
                ]);
            }

            $subtotal = 0.0;
            foreach ($request->items as $itemData) {
                $qty = (float) $itemData['quantity'];
                $price = (float) $itemData['unit_price'];
                $subtotal += round($qty * $price, 2);
            }
            $subtotal = round($subtotal, 2);

            $taxRate = (float) ($request->tax_rate ?? 0);
            $taxAmount = $taxRate > 0 ? round($subtotal * ($taxRate / 100), 2) : round((float) ($request->tax_amount ?? 0), 2);
            $grandTotal = round($subtotal + $taxAmount, 2);

            if ($grandTotal < (float) $lockedInvoice->paid_amount) {
                throw ValidationException::withMessages([
                    'items' => 'Total tagihan tidak boleh lebih kecil dari jumlah yang sudah dibayar (Rp '.number_format((float) $lockedInvoice->paid_amount, 0, ',', '.').').',
                ]);
            }

            $warehouseId = $request->filled('warehouse_id')
                ? (int) $request->warehouse_id
                : ($lockedInvoice->warehouse_id ?: ($lockedInvoice->goodsReceipt?->warehouse_id ?: Warehouse::where('is_active', true)->value('id')));

            $isDraft = $lockedInvoice->status === 'draft';
            $newStatus = $isDraft
                ? 'draft'
                : ((float) $lockedInvoice->paid_amount > 0
                    ? ((float) $lockedInvoice->paid_amount >= $grandTotal ? 'paid' : 'partial')
                    : 'unpaid');

            $lockedInvoice->update([
                'supplier_id' => $request->supplier_id,
                'warehouse_id' => $warehouseId,
                'supplier_invoice_number' => $request->supplier_invoice_number,
                'invoice_date' => $request->invoice_date,
                'due_date' => $request->due_date,
                'subtotal' => $subtotal,
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmount,
                'grand_total' => $grandTotal,
                'status' => $newStatus,
                'notes' => $request->notes,
            ]);

            $lockedInvoice->items()->delete();
            foreach ($request->items as $itemData) {
                $qty = (float) $itemData['quantity'];
                $price = (float) $itemData['unit_price'];
                $line = round($qty * $price, 2);

                PurchaseInvoiceItem::create([
                    'purchase_invoice_id' => $lockedInvoice->id,
                    'item_id' => $itemData['item_id'],
                    'quantity' => $qty,
                    'koli' => $itemData['koli'] ?? null,
                    'unit_price' => $price,
                    'subtotal' => $line,
                ]);
            }

            if ($isDraft) {
                return;
            }

            $lockedInvoice->load(['supplier', 'items.item.category', 'journal']);
            $isDirect = empty($lockedInvoice->goods_receipt_id);

            if ($isDirect) {
                $this->reconcileDirectPurchaseStock($lockedInvoice, $inventoryService, $request->invoice_date);
                $categoryDebits = $this->applyDirectPurchaseStockAndCollectDebits($lockedInvoice, $warehouseId, $inventoryService);
            } else {
                $categoryDebits = $this->collectGrnInvoiceDebits($lockedInvoice);
            }

            $journalEntries = $this->buildPurchaseInvoiceJournalEntries($lockedInvoice, $categoryDebits, $isDirect);

            if ($lockedInvoice->journal_id && $lockedInvoice->journal) {
                $lockedInvoice->journal->entries()->delete();
                $lockedInvoice->journal->update([
                    'transaction_date' => $request->invoice_date,
                    'description' => 'Faktur Pembelian '.$lockedInvoice->invoice_number.' - '.$lockedInvoice->supplier->name,
                    'total_debit' => $grandTotal,
                    'total_credit' => $grandTotal,
                    'is_balanced' => true,
                ]);
                foreach ($journalEntries as $entry) {
                    if (round((float) ($entry['amount'] ?? 0), 2) <= 0) {
                        continue;
                    }
                    $lockedInvoice->journal->entries()->create($entry);
                }
            } else {
                $journal = $journalService->createJournal(
                    'PURCHASE_INVOICE',
                    $lockedInvoice->id,
                    $lockedInvoice->invoice_number,
                    'Faktur Pembelian '.$lockedInvoice->invoice_number.' - '.$lockedInvoice->supplier->name,
                    $journalEntries,
                    $request->invoice_date,
                    auth()->id()
                );
                $lockedInvoice->update(['journal_id' => $journal->id]);
            }
        });

        $updateMessage = 'Faktur pembelian berhasil diperbarui.';
        if ($request->expectsJson()) {
            session()->flash('success', $updateMessage);

            return response()->json([
                'success' => true,
                'message' => $updateMessage,
                'redirect' => route('procurement.invoices.show', $invoice->id),
            ]);
        }

        return redirect()->route('procurement.invoices.show', $invoice->id)->with('success', $updateMessage);
    }

    /**
     * Cancel (void) a purchase invoice: keeps the document for audit, reverses direct purchase stock
     * if confirmed without GRN, and posts a reversing journal so double-entry GL stays balanced.
     */
    public function invoiceCancel(
        PurchaseInvoice $invoice,
        InventoryService $inventoryService,
        JournalService $journalService
    ): RedirectResponse {
        if ($invoice->status === 'cancelled') {
            return back()->with('error', 'Faktur pembelian sudah dibatalkan sebelumnya.');
        }

        if ($invoice->status === 'paid' || (float) $invoice->paid_amount > 0) {
            return back()->with('error', 'Faktur pembelian yang sudah memiliki pembayaran tidak dapat dibatalkan.');
        }

        if (PurchaseReturn::where('purchase_invoice_id', $invoice->id)->exists()) {
            return back()->with('error', 'Faktur pembelian sudah memiliki retur sehingga tidak dapat dibatalkan.');
        }

        DB::transaction(function () use ($invoice, $inventoryService, $journalService): void {
            $lockedInvoice = PurchaseInvoice::with('journal')->lockForUpdate()->findOrFail($invoice->id);
            if ($lockedInvoice->status === 'cancelled') {
                return;
            }

            $cancelDate = date('Y-m-d');

            if ($lockedInvoice->isConfirmed()) {
                if (empty($lockedInvoice->goods_receipt_id)) {
                    $this->reconcileDirectPurchaseStock($lockedInvoice, $inventoryService, $cancelDate);
                }

                if ($lockedInvoice->journal) {
                    $journalService->reverseJournal(
                        $lockedInvoice->journal,
                        'PURCHASE_INVOICE_CANCEL',
                        'Pembatalan Faktur Pembelian '.$lockedInvoice->invoice_number,
                        $cancelDate,
                        auth()->id()
                    );
                }
            }

            $lockedInvoice->update(['status' => 'cancelled']);
        });

        return redirect()
            ->route('procurement.invoices.show', $invoice->id)
            ->with('success', 'Faktur pembelian '.$invoice->invoice_number.' berhasil dibatalkan. Stok dan jurnal pembalik telah dicatat.');
    }

    public function invoiceDestroy(PurchaseInvoice $invoice, InventoryService $inventoryService): RedirectResponse
    {
        if ($invoice->status === 'paid' || (float) $invoice->paid_amount > 0) {
            return back()->with('error', 'Faktur yang sudah memiliki pembayaran tidak dapat dihapus.');
        }

        $deleted = DB::transaction(function () use ($invoice, $inventoryService): bool {
            $lockedInvoice = PurchaseInvoice::with('journal')->lockForUpdate()->findOrFail($invoice->id);
            if ($lockedInvoice->status === 'paid' || (float) $lockedInvoice->paid_amount > 0) {
                return false;
            }

            if ($lockedInvoice->isConfirmed() && empty($lockedInvoice->goods_receipt_id)) {
                $this->reconcileDirectPurchaseStock($lockedInvoice, $inventoryService);
            }

            if ($lockedInvoice->journal) {
                $lockedInvoice->journal->entries()->delete();
                $lockedInvoice->journal->delete();
            }
            $lockedInvoice->items()->delete();
            $lockedInvoice->delete();

            return true;
        });

        if (! $deleted) {
            return back()->with('error', 'Faktur yang sudah memiliki pembayaran tidak dapat dihapus.');
        }

        return redirect()->route('procurement.invoices.index')->with('success', 'Faktur pembelian berhasil dihapus.');
    }

    /**
     * Ensure COA 1301 (Unbilled GRN) exists and return it without ever falling back to 2001.
     */
    private function resolveUnbilledGrnAccount(): ChartOfAccount
    {
        return ChartOfAccount::firstOrCreate(
            ['code' => '1301'],
            [
                'name' => 'Penerimaan Barang Belum Ditagih (Unbilled GRN)',
                'type' => 'asset',
                'normal_balance' => 'debit',
                'is_active' => true,
            ]
        );
    }

    /**
     * Validation rule for koli allowing numeric (>= 0) or formatted strings like "3 Bal".
     */
    private function koliValidationRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }

            if (! is_string($value) && ! is_numeric($value)) {
                $fail('Format jumlah koli tidak valid.');

                return;
            }

            if (is_string($value) && mb_strlen($value) > 255) {
                $fail('Jumlah koli maksimal 255 karakter.');

                return;
            }

            try {
                InventoryService::parseKoliValue($value);
            } catch (InvalidArgumentException $e) {
                $fail($e->getMessage());
            }
        };
    }

    /**
     * Confirm a PurchaseInvoice: record direct stock (when no GRN), post AP journal, and mark confirmed.
     */
    private function confirmPurchaseInvoice(
        PurchaseInvoice $invoice,
        ?int $warehouseId,
        InventoryService $inventoryService,
        JournalService $journalService
    ): PurchaseInvoice {
        $invoice->load(['supplier', 'goodsReceipt', 'items.item.category']);

        $effectiveWarehouseId = $warehouseId
            ?: ($invoice->warehouse_id ?: ($invoice->goodsReceipt?->warehouse_id ?: Warehouse::where('is_active', true)->value('id')));
        $isDirect = empty($invoice->goods_receipt_id);

        if ($isDirect && $effectiveWarehouseId) {
            $categoryDebits = $this->applyDirectPurchaseStockAndCollectDebits($invoice, $effectiveWarehouseId, $inventoryService);
        } elseif ($isDirect) {
            $categoryDebits = $this->collectDirectPurchaseDebitsWithoutStock($invoice);
        } else {
            $categoryDebits = $this->collectGrnInvoiceDebits($invoice);
        }

        $journalEntries = $this->buildPurchaseInvoiceJournalEntries($invoice, $categoryDebits, $isDirect);

        $journal = $journalService->createJournal(
            'PURCHASE_INVOICE',
            $invoice->id,
            $invoice->invoice_number,
            'Faktur Tagihan Hutang Supplier '.$invoice->invoice_number.' dari '.$invoice->supplier->name,
            $journalEntries,
            $invoice->invoice_date->format('Y-m-d'),
            auth()->id()
        );

        $invoice->update([
            'status' => 'unpaid',
            'warehouse_id' => $effectiveWarehouseId ?? $invoice->warehouse_id,
            'journal_id' => $journal->id,
            'confirmed_at' => now(),
            'confirmed_by_id' => auth()->id(),
        ]);

        return $invoice;
    }

    /**
     * Record DIRECT_PURCHASE stock movements, recalculate Moving Average HPP, and aggregate debit accounts.
     *
     * @return array<int, float>
     */
    private function applyDirectPurchaseStockAndCollectDebits(
        PurchaseInvoice $invoice,
        ?int $warehouseId,
        InventoryService $inventoryService
    ): array {
        $categoryDebits = [];

        foreach ($invoice->items as $invItem) {
            $item = Item::with('category')->findOrFail($invItem->item_id);
            $qty = (float) $invItem->quantity;
            $price = (float) $invItem->unit_price;
            $line = round((float) $invItem->subtotal, 2);

            if ($warehouseId && $item->isPhysical()) {
                $oldStock = (float) $item->current_stock;
                $oldCost = (float) $item->purchase_price;
                $avgCost = $oldStock <= 0
                    ? $price
                    : (($oldStock * $oldCost) + ($qty * $price)) / ($oldStock + $qty);

                $inventoryService->recordStockMovement(
                    $item->id,
                    $warehouseId,
                    'DIRECT_PURCHASE',
                    $invoice->id,
                    $invoice->invoice_number,
                    'in',
                    $qty,
                    $price,
                    'Pembelian Langsung Tagihan AP '.$invoice->invoice_number,
                    $invoice->invoice_date->format('Y-m-d'),
                    $invItem->koli
                );

                $item->update(['purchase_price' => round($avgCost, 2)]);
            }

            $debitAccId = $item->getEffectiveInventoryAccountId()
                ?: ($item->getEffectivePurchaseAccountId() ?: ChartOfAccount::where('code', '1201')->first()?->id);

            if ($debitAccId) {
                $categoryDebits[$debitAccId] = round(($categoryDebits[$debitAccId] ?? 0.0) + $line, 2);
            }
        }

        return $categoryDebits;
    }

    /**
     * Aggregate debit GL accounts for a direct purchase invoice when no active warehouse exists.
     *
     * @return array<int, float>
     */
    private function collectDirectPurchaseDebitsWithoutStock(PurchaseInvoice $invoice): array
    {
        $categoryDebits = [];

        foreach ($invoice->items as $invItem) {
            $item = $invItem->item;
            $line = round((float) $invItem->subtotal, 2);
            $debitAccId = $item->getEffectiveInventoryAccountId()
                ?: ($item->getEffectivePurchaseAccountId() ?: ChartOfAccount::where('code', '1201')->first()?->id);

            if ($debitAccId) {
                $categoryDebits[$debitAccId] = round(($categoryDebits[$debitAccId] ?? 0.0) + $line, 2);
            }
        }

        return $categoryDebits;
    }

    /**
     * Aggregate debit GL accounts (1301 Unbilled GRN) for a GRN-linked purchase invoice.
     *
     * @return array<int, float>
     */
    private function collectGrnInvoiceDebits(PurchaseInvoice $invoice): array
    {
        $unbilledAccount = $this->resolveUnbilledGrnAccount();
        $totalSubtotal = 0.0;

        foreach ($invoice->items as $invItem) {
            $totalSubtotal += round((float) $invItem->subtotal, 2);
        }

        return [$unbilledAccount->id => round($totalSubtotal, 2)];
    }

    /**
     * Build double-entry journal lines for a confirmed PurchaseInvoice.
     *
     * @param  array<int, float>  $categoryDebits
     * @return array<int, array<string, mixed>>
     */
    private function buildPurchaseInvoiceJournalEntries(PurchaseInvoice $invoice, array $categoryDebits, bool $isDirect): array
    {
        $apAccount = ChartOfAccount::where('code', '2001')->first() ?: ChartOfAccount::where('type', 'liability')->first();
        $taxAccount = ChartOfAccount::where('code', '1103')->first() ?: ChartOfAccount::where('code', '2003')->first();
        $taxAmount = round((float) $invoice->tax_amount, 2);
        $grandTotal = round((float) $invoice->grand_total, 2);

        $journalEntries = [];

        foreach ($categoryDebits as $accId => $amount) {
            $journalEntries[] = [
                'account_id' => $accId,
                'type' => 'debit',
                'amount' => round((float) $amount, 2),
                'memo' => ($isDirect ? 'Pembelian Persediaan Langsung ' : 'Tagihan GRN ').$invoice->invoice_number,
            ];
        }

        if ($taxAmount > 0 && $taxAccount) {
            $journalEntries[] = [
                'account_id' => $taxAccount->id,
                'type' => 'debit',
                'amount' => $taxAmount,
                'memo' => 'PPN Masukan Faktur Pembelian '.$invoice->invoice_number,
            ];
        }

        if ($apAccount) {
            $journalEntries[] = [
                'account_id' => $apAccount->id,
                'type' => 'credit',
                'amount' => $grandTotal,
                'memo' => 'Hutang Usaha AP '.$invoice->invoice_number.' - '.$invoice->supplier->name,
            ];
        }

        return $journalEntries;
    }

    /**
     * Reverse any net active DIRECT_PURCHASE stock movements for a PurchaseInvoice without double-reversing.
     */
    private function reconcileDirectPurchaseStock(
        PurchaseInvoice $invoice,
        InventoryService $inventoryService,
        ?string $transactionDate = null
    ): void {
        $ledgers = StockLedger::whereIn('reference_type', ['DIRECT_PURCHASE', 'DIRECT_PURCHASE_REVERSAL'])
            ->where('reference_id', $invoice->id)
            ->get();

        if ($ledgers->isEmpty()) {
            return;
        }

        $grouped = [];
        foreach ($ledgers as $ledger) {
            $key = $ledger->item_id.':'.$ledger->warehouse_id;
            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'item_id' => (int) $ledger->item_id,
                    'warehouse_id' => (int) $ledger->warehouse_id,
                    'net_qty' => 0.0,
                    'net_koli' => 0.0,
                    'unit_cost' => (float) $ledger->unit_cost,
                ];
            }

            $sign = $ledger->type === 'in' ? 1.0 : -1.0;
            $grouped[$key]['net_qty'] += $sign * (float) $ledger->quantity;
            $grouped[$key]['net_koli'] += $sign * (float) ($ledger->koli ?? 0);
            if ($ledger->type === 'in') {
                $grouped[$key]['unit_cost'] = (float) $ledger->unit_cost;
            }
        }

        $effectiveDate = $transactionDate ?: date('Y-m-d');

        foreach ($grouped as $entry) {
            $netQty = round($entry['net_qty'], 2);
            $netKoli = round($entry['net_koli'], 2);

            if (abs($netQty) < 0.005 && abs($netKoli) < 0.005) {
                continue;
            }

            $item = Item::find($entry['item_id']);
            if (! $item || ! $item->isPhysical()) {
                continue;
            }

            $reversalType = $netQty >= 0 ? 'out' : 'in';

            $inventoryService->recordStockMovement(
                $entry['item_id'],
                $entry['warehouse_id'],
                'DIRECT_PURCHASE_REVERSAL',
                $invoice->id,
                $invoice->invoice_number,
                $reversalType,
                abs($netQty),
                $entry['unit_cost'],
                'Pembalikan Stok Tagihan Pembelian Langsung '.$invoice->invoice_number,
                $effectiveDate,
                abs($netKoli)
            );
        }
    }

    public function poPrint(PurchaseOrder $po): View
    {
        $po->load(['supplier', 'requisition', 'creator', 'items.item.unit']);
        $po->setRelation('purchaseRequisition', $po->requisition);
        $po->setRelation('createdByUser', $po->creator);

        return view('procurement.po.print', compact('po'));
    }

    public function grnCancel(GoodsReceipt $grn, InventoryService $inventoryService, JournalService $journalService): RedirectResponse
    {
        if ($grn->status === 'cancelled') {
            return back()->with('error', 'Penerimaan Barang (GRN) sudah dibatalkan sebelumnya.');
        }

        $hasActiveInvoice = PurchaseInvoice::where('goods_receipt_id', $grn->id)
            ->where('status', '!=', 'cancelled')
            ->exists();
        if ($hasActiveInvoice) {
            return back()->with('error', 'GRN terkunci karena sudah dibuatkan Tagihan Pembelian (AP) aktif. Batalkan Tagihan terlebih dahulu.');
        }

        DB::transaction(function () use ($grn, $inventoryService, $journalService): void {
            $locked = GoodsReceipt::with(['items', 'journal'])->lockForUpdate()->findOrFail($grn->id);
            if ($locked->status === 'cancelled') {
                return;
            }

            $cancelDate = date('Y-m-d');
            $inLedgers = StockLedger::where('reference_id', $locked->id)
                ->where('reference_type', 'GRN')
                ->where('type', 'in')
                ->get();

            foreach ($inLedgers as $ledger) {
                $inventoryService->recordStockMovement(
                    $ledger->item_id,
                    $ledger->warehouse_id,
                    'GRN_CANCEL',
                    $locked->id,
                    $locked->grn_number,
                    'out',
                    (float) $ledger->quantity,
                    (float) $ledger->unit_cost,
                    'Pembatalan Penerimaan Barang '.$locked->grn_number,
                    $cancelDate,
                    $ledger->koli
                );
            }

            if ($locked->journal) {
                $journalService->reverseJournal(
                    $locked->journal,
                    'GRN_CANCEL',
                    'Pembatalan Penerimaan Barang '.$locked->grn_number,
                    $cancelDate,
                    auth()->id()
                );
            }

            $locked->update(['status' => 'cancelled']);
        });

        return back()->with('success', 'Penerimaan Barang '.$grn->grn_number.' berhasil dibatalkan, stok dikurangi kembali, dan jurnal pembalik dicatat.');
    }

    public function grnPrint(GoodsReceipt $grn)
    {
        $grn->load(['supplier', 'purchaseOrder', 'warehouse', 'receivedBy', 'items.item.unit']);

        return view('procurement.grn.print', compact('grn'));
    }

    public function invoicePrint(PurchaseInvoice $invoice): View|RedirectResponse
    {
        if (PrintBuilderService::isModuleLinked('purchase_invoice')) {
            return redirect()->route('print-builder.print', ['docType' => 'purchase_invoice', 'id' => $invoice->id]);
        }

        $invoice->load(['supplier', 'purchaseOrder', 'goodsReceipt', 'warehouse', 'creator', 'confirmedBy', 'items.item.unit']);

        return view('procurement.invoices.print', compact('invoice'));
    }

    // ==========================================
    // 5. PURCHASE RETURNS (RETUR PEMBELIAN)
    // ==========================================
    public function returnIndex(Request $request)
    {
        $query = PurchaseReturn::with(['supplier', 'warehouse', 'branch', 'purchaseInvoice', 'createdBy'])->latest();

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->supplier_id);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('return_number', 'like', "%{$s}%")
                    ->orWhereHas('supplier', fn ($sq) => $sq->where('name', 'like', "%{$s}%"));
            });
        }

        $returns = $query->paginate(15);
        $suppliers = Contact::suppliers()->orderBy('name')->get();

        return view('procurement.returns.index', compact('returns', 'suppliers'));
    }

    public function returnCreate(Request $request)
    {
        $suppliers = Contact::suppliers()->where('is_active', true)->orderBy('name')->get();
        $warehouses = Warehouse::where('is_active', true)->orderBy('name')->get();
        $branches = Branch::where('is_active', true)->orderBy('name')->get();
        $items = Item::where('is_active', true)->with('unit')->orderBy('name')->get();
        $invoices = PurchaseInvoice::with(['supplier', 'items.item.unit'])
            ->whereIn('status', ['unpaid', 'partial'])
            ->latest()
            ->get();
        $cashAccounts = ChartOfAccount::where('is_cash_or_bank', true)->where('is_active', true)->get();

        $selectedInvoiceId = $request->query('purchase_invoice_id');
        $selectedInvoice = $selectedInvoiceId ? PurchaseInvoice::with(['supplier', 'items.item.unit'])->find($selectedInvoiceId) : null;

        return view('procurement.returns.create', compact('suppliers', 'warehouses', 'branches', 'items', 'invoices', 'cashAccounts', 'selectedInvoice'));
    }

    public function returnStore(Request $request, InventoryService $inventoryService, JournalService $journalService)
    {
        $request->validate([
            'supplier_id' => ['required', 'exists:contacts,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'return_date' => ['required', 'date'],
            'refund_method' => ['required', 'in:potong_hutang,tunai_kas'],
            'cash_account_id' => ['nullable', 'exists:chart_of_accounts,id'],
            'purchase_invoice_id' => ['nullable', 'exists:purchase_invoices,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'exists:items,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.koli' => [$this->koliValidationRule()],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ]);

        $return = DB::transaction(function () use ($request, $inventoryService, $journalService) {
            $linkedInvoice = null;
            if ($request->refund_method === 'potong_hutang' && $request->filled('purchase_invoice_id')) {
                $linkedInvoice = PurchaseInvoice::lockForUpdate()->findOrFail($request->purchase_invoice_id);
                if (in_array($linkedInvoice->status, ['draft', 'cancelled'], true)) {
                    throw ValidationException::withMessages([
                        'purchase_invoice_id' => 'Faktur pembelian berstatus draft atau dibatalkan tidak dapat digunakan untuk retur potong hutang.',
                    ]);
                }
            }

            $returnNo = DocumentNumberHelper::next('purchase_returns', 'return_number', 'PRET');

            $subtotal = 0.0;
            foreach ($request->items as $itemData) {
                $qty = (float) $itemData['quantity'];
                $price = (float) $itemData['unit_price'];
                $subtotal += round($qty * $price, 2);
            }
            $subtotal = round($subtotal, 2);

            $taxRate = (float) ($request->tax_rate ?? 0);
            $taxAmount = $taxRate > 0 ? round($subtotal * ($taxRate / 100), 2) : round((float) ($request->tax_amount ?? 0), 2);
            $grandTotal = round($subtotal + $taxAmount, 2);

            $purchaseReturn = PurchaseReturn::create([
                'return_number' => $returnNo,
                'purchase_invoice_id' => $request->purchase_invoice_id,
                'supplier_id' => $request->supplier_id,
                'warehouse_id' => $request->warehouse_id,
                'branch_id' => $request->branch_id,
                'return_date' => $request->return_date,
                'subtotal' => $subtotal,
                'tax_amount' => $taxAmount,
                'grand_total' => $grandTotal,
                'refund_method' => $request->refund_method,
                'cash_account_id' => $request->cash_account_id,
                'status' => 'completed',
                'notes' => $request->notes,
                'created_by_id' => auth()->id(),
            ]);

            $categoryCredits = [];

            foreach ($request->items as $itemData) {
                $item = Item::findOrFail($itemData['item_id']);
                $qty = (float) $itemData['quantity'];
                $price = (float) $itemData['unit_price'];
                $lineTotal = round($qty * $price, 2);

                PurchaseReturnItem::create([
                    'purchase_return_id' => $purchaseReturn->id,
                    'item_id' => $item->id,
                    'unit_id' => $item->unit_id,
                    'quantity' => $qty,
                    'koli' => $itemData['koli'] ?? null,
                    'unit_price' => $price,
                    'total_price' => $lineTotal,
                    'reason' => $itemData['reason'] ?? null,
                ]);

                // Stock Out (Keluarkan stok dari gudang karena retur ke supplier)
                if ($item->isPhysical()) {
                    $inventoryService->recordStockMovement(
                        $item->id,
                        $request->warehouse_id,
                        'PURCHASE_RETURN',
                        $purchaseReturn->id,
                        $purchaseReturn->return_number,
                        'out',
                        $qty,
                        $price,
                        'Retur Pembelian '.$purchaseReturn->return_number.' ke Supplier',
                        $request->return_date,
                        $itemData['koli'] ?? null
                    );
                }

                $invAccId = $item->getEffectiveInventoryAccountId()
                    ?: ChartOfAccount::where('code', '1201')->first()?->id;

                if ($invAccId) {
                    $categoryCredits[$invAccId] = round(($categoryCredits[$invAccId] ?? 0.0) + $lineTotal, 2);
                }
            }

            // Journal entries:
            // Debit: Hutang Usaha (2001) / Kas Bank (if refund cash)
            // Credit: Persediaan Barang (1201) & PPN Masukan (if any)
            $apAccount = ChartOfAccount::where('code', '2001')->first() ?: ChartOfAccount::where('type', 'liability')->first();
            $refundAccId = ($request->refund_method === 'tunai_kas' && $request->cash_account_id)
                ? $request->cash_account_id
                : ($apAccount ? $apAccount->id : null);

            $taxAccount = ChartOfAccount::where('code', '1103')->first() ?: ChartOfAccount::where('code', '2003')->first();

            $journalEntries = [];

            if ($refundAccId) {
                $journalEntries[] = [
                    'account_id' => $refundAccId,
                    'type' => 'debit',
                    'amount' => $grandTotal,
                    'memo' => 'Retur Pembelian '.$purchaseReturn->return_number.' ('.$request->refund_method.')',
                ];
            }

            foreach ($categoryCredits as $accId => $amt) {
                $journalEntries[] = [
                    'account_id' => $accId,
                    'type' => 'credit',
                    'amount' => $amt,
                    'memo' => 'Pengurangan Persediaan Retur Pembelian '.$purchaseReturn->return_number,
                ];
            }

            if ($taxAmount > 0 && $taxAccount) {
                $journalEntries[] = [
                    'account_id' => $taxAccount->id,
                    'type' => 'credit',
                    'amount' => $taxAmount,
                    'memo' => 'Kredit PPN Masukan Retur Pembelian '.$purchaseReturn->return_number,
                ];
            }

            $journal = $journalService->createJournal(
                'PURCHASE_RETURN',
                $purchaseReturn->id,
                $purchaseReturn->return_number,
                'Retur Pembelian '.$purchaseReturn->return_number.' ke '.$purchaseReturn->supplier->name,
                $journalEntries,
                $request->return_date,
                auth()->id()
            );

            $purchaseReturn->update(['journal_id' => $journal->id]);

            // Adjust invoice remaining balance if linked
            if ($linkedInvoice) {
                $newPaid = (float) $linkedInvoice->paid_amount + $grandTotal;
                $linkedInvoice->update([
                    'paid_amount' => $newPaid,
                    'status' => $newPaid >= (float) $linkedInvoice->grand_total ? 'paid' : 'partial',
                ]);
            }

            return $purchaseReturn;
        });

        return redirect()->route('procurement.returns.show', $return->id)->with('success', 'Retur Pembelian berhasil dicatat, stok gudang dipotong, dan jurnal diposting.');
    }

    public function returnShow(PurchaseReturn $return)
    {
        $return->load(['supplier', 'warehouse', 'branch', 'purchaseInvoice', 'cashAccount', 'items.item.unit', 'journal.entries.account', 'createdBy']);

        return view('procurement.returns.show', compact('return'));
    }

    public function returnPrint(PurchaseReturn $return)
    {
        $return->load(['supplier', 'warehouse', 'branch', 'purchaseInvoice', 'items.item.unit', 'createdBy']);

        return view('procurement.returns.print', compact('return'));
    }
}

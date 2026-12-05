<?php

namespace App\Http\Controllers;

use App\Models\CashTransaction;
use App\Models\ChartOfAccount;
use App\Models\Contact;
use App\Models\GoodsReceipt;
use App\Models\PurchaseInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class OperationalReportController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:view_sales_titipan_report', only: ['salesDetailTitipan']),
            new Middleware('permission:print_sales_titipan_report,view_sales_titipan_report', only: ['salesDetailTitipanPrint']),
            new Middleware('permission:view_procurement_reports', only: ['purchases', 'goodsReceipts']),
            new Middleware('permission:print_procurement_reports,view_procurement_reports', only: ['purchasesPrint', 'goodsReceiptsPrint']),
            new Middleware('permission:view_finance_payment_report', only: ['payments']),
            new Middleware('permission:print_finance_payment_report,view_finance_payment_report', only: ['paymentsPrint']),
        ];
    }

    public function salesDetailTitipan(Request $request): View
    {
        return view('reports.sales_detail_titipan', $this->buildSalesDetailTitipanData($request));
    }

    public function salesDetailTitipanPrint(Request $request): View
    {
        return view('reports.sales_detail_titipan_print', $this->buildSalesDetailTitipanData($request));
    }

    public function purchases(Request $request): View
    {
        return view('reports.purchases', $this->buildPurchasesData($request));
    }

    public function purchasesPrint(Request $request): View
    {
        return view('reports.purchases_print', $this->buildPurchasesData($request));
    }

    public function goodsReceipts(Request $request): View
    {
        return view('reports.grn', $this->buildGoodsReceiptsData($request));
    }

    public function goodsReceiptsPrint(Request $request): View
    {
        return view('reports.grn_print', $this->buildGoodsReceiptsData($request));
    }

    public function payments(Request $request): View
    {
        return view('reports.payments', $this->buildPaymentsData($request));
    }

    public function paymentsPrint(Request $request): View
    {
        return view('reports.payments_print', $this->buildPaymentsData($request));
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSalesDetailTitipanData(Request $request): array
    {
        $startDate = $request->query('start_date', date('Y-m-01'));
        $endDate = $request->query('end_date', date('Y-m-d'));
        $customerId = $request->query('customer_id');
        $status = $request->query('status');
        $onlyTitipan = $request->boolean('only_titipan');

        $query = SalesInvoiceItem::with(['invoice.customer', 'item.unit'])
            ->whereHas('invoice', function ($q) use ($startDate, $endDate, $customerId, $status) {
                $q->whereDate('invoice_date', '>=', $startDate)
                    ->whereDate('invoice_date', '<=', $endDate);

                if ($customerId) {
                    $q->where('customer_id', $customerId);
                }

                if ($status) {
                    $q->where('status', $status);
                } else {
                    $q->where('status', '!=', 'cancelled');
                }
            });

        if ($onlyTitipan) {
            $query->where('titipan', '>', 0);
        }

        $rows = $query->orderByDesc('id')->get();

        $totalQty = 0.0;
        $totalBaseNominal = 0.0;
        $totalTitipan = 0.0;
        $totalSubtotal = 0.0;

        foreach ($rows as $row) {
            $qty = (float) $row->quantity;
            $base = round($qty * (float) $row->unit_price, 2);
            $titipanAmt = round($qty * (float) ($row->titipan ?? 0), 2);
            $totalQty += $qty;
            $totalBaseNominal += $base;
            $totalTitipan += $titipanAmt;
            $totalSubtotal += (float) $row->subtotal;
        }

        $customers = Contact::customers()->orderBy('name')->get(['id', 'code', 'name']);

        return compact(
            'rows',
            'customers',
            'startDate',
            'endDate',
            'customerId',
            'status',
            'onlyTitipan',
            'totalQty',
            'totalBaseNominal',
            'totalTitipan',
            'totalSubtotal'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPurchasesData(Request $request): array
    {
        $startDate = $request->query('start_date', date('Y-m-01'));
        $endDate = $request->query('end_date', date('Y-m-d'));
        $supplierId = $request->query('supplier_id');
        $status = $request->query('status');

        $query = PurchaseInvoice::with(['supplier', 'goodsReceipt', 'items.item.unit'])
            ->whereDate('invoice_date', '>=', $startDate)
            ->whereDate('invoice_date', '<=', $endDate);

        if ($supplierId) {
            $query->where('supplier_id', $supplierId);
        }

        if ($status) {
            $query->where('status', $status);
        } else {
            $query->where('status', '!=', 'cancelled');
        }

        $invoices = $query->orderByDesc('invoice_date')->orderByDesc('id')->get();
        $suppliers = Contact::suppliers()->orderBy('name')->get(['id', 'code', 'name']);

        $totalSubtotal = (float) $invoices->sum('subtotal');
        $totalTax = (float) $invoices->sum('tax_amount');
        $totalGrand = (float) $invoices->sum('grand_total');
        $totalPaid = (float) $invoices->sum('paid_amount');
        $totalRemaining = (float) $invoices->sum(fn (PurchaseInvoice $inv) => $inv->remaining_balance);

        return compact(
            'invoices',
            'suppliers',
            'startDate',
            'endDate',
            'supplierId',
            'status',
            'totalSubtotal',
            'totalTax',
            'totalGrand',
            'totalPaid',
            'totalRemaining'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function buildGoodsReceiptsData(Request $request): array
    {
        $startDate = $request->query('start_date', date('Y-m-01'));
        $endDate = $request->query('end_date', date('Y-m-d'));
        $supplierId = $request->query('supplier_id');
        $warehouseId = $request->query('warehouse_id');

        $query = GoodsReceipt::with(['supplier', 'warehouse', 'purchaseOrder', 'items.item.unit'])
            ->whereDate('receipt_date', '>=', $startDate)
            ->whereDate('receipt_date', '<=', $endDate);

        if ($supplierId) {
            $query->where('supplier_id', $supplierId);
        }

        if ($warehouseId) {
            $query->where('warehouse_id', $warehouseId);
        }

        $receipts = $query->orderByDesc('receipt_date')->orderByDesc('id')->get();
        $suppliers = Contact::suppliers()->orderBy('name')->get(['id', 'code', 'name']);
        $warehouses = Warehouse::orderBy('name')->get(['id', 'code', 'name']);

        $totalQty = 0.0;
        $totalValue = 0.0;
        foreach ($receipts as $grn) {
            foreach ($grn->items as $it) {
                $totalQty += (float) $it->quantity;
                $totalValue += round((float) $it->quantity * (float) $it->unit_cost, 2);
            }
        }

        return compact(
            'receipts',
            'suppliers',
            'warehouses',
            'startDate',
            'endDate',
            'supplierId',
            'warehouseId',
            'totalQty',
            'totalValue'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPaymentsData(Request $request): array
    {
        $startDate = $request->query('start_date', date('Y-m-01'));
        $endDate = $request->query('end_date', date('Y-m-d'));
        $type = $request->query('type');
        $accountId = $request->query('account_id');
        $contactId = $request->query('contact_id');

        $query = CashTransaction::with(['account', 'targetAccount', 'contact', 'creator'])
            ->whereDate('transaction_date', '>=', $startDate)
            ->whereDate('transaction_date', '<=', $endDate);

        if ($type) {
            $query->where('type', $type);
        }

        if ($accountId) {
            $query->where('account_id', $accountId);
        }

        if ($contactId) {
            $query->where('contact_id', $contactId);
        }

        $transactions = $query->orderByDesc('transaction_date')->orderByDesc('id')->get();
        $accounts = ChartOfAccount::where('is_cash_or_bank', true)->orderBy('code')->get(['id', 'code', 'name']);
        $contacts = Contact::orderBy('name')->get(['id', 'code', 'name', 'type']);

        $totalCashIn = (float) $transactions->where('type', 'cash_in')->sum('total_amount');
        $totalCashOut = (float) $transactions->where('type', 'cash_out')->sum('total_amount');
        $totalTransfer = (float) $transactions->where('type', 'transfer')->sum('total_amount');
        $netCashFlow = $totalCashIn - $totalCashOut;

        return compact(
            'transactions',
            'accounts',
            'contacts',
            'startDate',
            'endDate',
            'type',
            'accountId',
            'contactId',
            'totalCashIn',
            'totalCashOut',
            'totalTransfer',
            'netCashFlow'
        );
    }
}

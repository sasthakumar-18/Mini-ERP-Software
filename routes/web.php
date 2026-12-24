<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CompanySelectionController;
use App\Http\Controllers\CreditNoteController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DebitNoteController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PurchaseInvoiceController;
use App\Http\Controllers\PurchaseReceiptController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SalesInvoiceController;
use App\Http\Controllers\SalesReceiptController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VendorController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/companies/select', [CompanySelectionController::class, 'create'])->name('companies.select');
    Route::post('/companies/select', [CompanySelectionController::class, 'store'])->name('companies.select.store');
    Route::post('/companies/switch', [CompanySelectionController::class, 'switch'])->name('companies.switch');

    Route::middleware('company')->group(function (): void {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/dashboard/charts/sales', [DashboardController::class, 'salesChart'])->name('dashboard.charts.sales');
        Route::get('/dashboard/charts/top-products', [DashboardController::class, 'topProductsChart'])->name('dashboard.charts.top-products');

        Route::resource('companies', CompanyController::class);
        Route::post('/companies/{company}/activate', [CompanyController::class, 'activate'])->name('companies.activate');
        Route::post('/companies/{company}/deactivate', [CompanyController::class, 'deactivate'])->name('companies.deactivate');
        Route::resource('users', UserController::class);
        Route::post('/users/{user}/activate', [UserController::class, 'activate'])->name('users.activate');
        Route::post('/users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');

        Route::resource('products', ProductController::class);
        Route::get('/customers/{customer}/statement', [CustomerController::class, 'exportStatement'])->name('customers.statement');
        Route::resource('customers', CustomerController::class);
        Route::get('/vendors/{vendor}/statement', [VendorController::class, 'exportStatement'])->name('vendors.statement');
        Route::resource('vendors', VendorController::class);

        Route::get('/sales/invoices', [SalesInvoiceController::class, 'index'])->name('sales.invoices.index');
        Route::get('/sales/invoices/export', [SalesInvoiceController::class, 'export'])->name('sales.invoices.export');
        Route::get('/sales/invoices/create', [SalesInvoiceController::class, 'create'])->name('sales.invoices.create');
        Route::get('/sales/invoices/{salesInvoice}', [SalesInvoiceController::class, 'show'])->name('sales.invoices.show');
        Route::get('/sales/invoices/{salesInvoice}/edit', [SalesInvoiceController::class, 'edit'])->name('sales.invoices.edit');
        Route::put('/sales/invoices/{salesInvoice}', [SalesInvoiceController::class, 'update'])->name('sales.invoices.update');
        Route::post('/sales/invoices/{salesInvoice}/cancel', [SalesInvoiceController::class, 'cancel'])->name('sales.invoices.cancel');
        Route::get('/sales/invoices/{salesInvoice}/print', [SalesInvoiceController::class, 'print'])->name('sales.invoices.print');
        Route::get('/sales/invoices/{salesInvoice}/pdf', [SalesInvoiceController::class, 'pdf'])->name('sales.invoices.pdf');

        Route::get('/sales/credit-notes', [CreditNoteController::class, 'index'])->name('sales.credit-notes.index');
        Route::get('/sales/credit-notes/create', [CreditNoteController::class, 'create'])->name('sales.credit-notes.create');
        Route::post('/sales/credit-notes', [CreditNoteController::class, 'store'])->name('sales.credit-notes.store');
        Route::get('/sales/credit-notes/{creditNote}', [CreditNoteController::class, 'show'])->name('sales.credit-notes.show');
        Route::post('/sales/credit-notes/{creditNote}/post', [CreditNoteController::class, 'post'])->name('sales.credit-notes.post');
        Route::post('/sales/credit-notes/{creditNote}/cancel', [CreditNoteController::class, 'cancel'])->name('sales.credit-notes.cancel');
        Route::get('/sales/credit-notes/{creditNote}/print', [CreditNoteController::class, 'print'])->name('sales.credit-notes.print');
        Route::get('/sales/credit-notes/{creditNote}/pdf', [CreditNoteController::class, 'pdf'])->name('sales.credit-notes.pdf');
        Route::get('/sales/receipts', [SalesReceiptController::class, 'index'])->name('sales.receipts.index');
        Route::get('/sales/receipts/create', [SalesReceiptController::class, 'create'])->name('sales.receipts.create');
        Route::get('/sales/receipts/customers/{customer}/open-invoices', [SalesReceiptController::class, 'openInvoices'])->name('sales.receipts.open-invoices');
        Route::post('/sales/receipts', [SalesReceiptController::class, 'store'])->name('sales.receipts.store');
        Route::get('/sales/receipts/{salesReceipt}', [SalesReceiptController::class, 'show'])->name('sales.receipts.show');
        Route::get('/sales/receipts/{salesReceipt}/allocate', [SalesReceiptController::class, 'allocate'])->name('sales.receipts.allocate');
        Route::post('/sales/receipts/{salesReceipt}/allocate', [SalesReceiptController::class, 'storeAllocate'])->name('sales.receipts.allocate.store');
        Route::post('/sales/receipts/{salesReceipt}/cancel', [SalesReceiptController::class, 'cancel'])->name('sales.receipts.cancel');
        Route::get('/sales/receipts/{salesReceipt}/print', [SalesReceiptController::class, 'print'])->name('sales.receipts.print');
        Route::get('/sales/receipts/{salesReceipt}/pdf', [SalesReceiptController::class, 'pdf'])->name('sales.receipts.pdf');
        Route::redirect('/sales', '/sales/invoices')->name('sales.index');

        Route::get('/purchases/invoices', [PurchaseInvoiceController::class, 'index'])->name('purchases.invoices.index');
        Route::get('/purchases/invoices/create', [PurchaseInvoiceController::class, 'create'])->name('purchases.invoices.create');
        Route::get('/purchases/invoices/vendors/{vendor}/outstanding', [PurchaseInvoiceController::class, 'vendorOutstanding'])->name('purchases.invoices.vendor-outstanding');
        Route::post('/purchases/invoices', [PurchaseInvoiceController::class, 'store'])->name('purchases.invoices.store');
        Route::get('/purchases/invoices/{purchaseInvoice}', [PurchaseInvoiceController::class, 'show'])->name('purchases.invoices.show');
        Route::get('/purchases/invoices/{purchaseInvoice}/edit', [PurchaseInvoiceController::class, 'edit'])->name('purchases.invoices.edit');
        Route::put('/purchases/invoices/{purchaseInvoice}', [PurchaseInvoiceController::class, 'update'])->name('purchases.invoices.update');
        Route::post('/purchases/invoices/{purchaseInvoice}/post', [PurchaseInvoiceController::class, 'post'])->name('purchases.invoices.post');
        Route::post('/purchases/invoices/{purchaseInvoice}/cancel', [PurchaseInvoiceController::class, 'cancel'])->name('purchases.invoices.cancel');
        Route::get('/purchases/invoices/{purchaseInvoice}/print', [PurchaseInvoiceController::class, 'print'])->name('purchases.invoices.print');
        Route::get('/purchases/invoices/{purchaseInvoice}/pdf', [PurchaseInvoiceController::class, 'pdf'])->name('purchases.invoices.pdf');

        Route::get('/purchases/debit-notes', [DebitNoteController::class, 'index'])->name('purchases.debit-notes.index');
        Route::get('/purchases/debit-notes/create', [DebitNoteController::class, 'create'])->name('purchases.debit-notes.create');
        Route::post('/purchases/debit-notes', [DebitNoteController::class, 'store'])->name('purchases.debit-notes.store');
        Route::get('/purchases/debit-notes/{debitNote}', [DebitNoteController::class, 'show'])->name('purchases.debit-notes.show');
        Route::post('/purchases/debit-notes/{debitNote}/post', [DebitNoteController::class, 'post'])->name('purchases.debit-notes.post');
        Route::post('/purchases/debit-notes/{debitNote}/cancel', [DebitNoteController::class, 'cancel'])->name('purchases.debit-notes.cancel');
        Route::get('/purchases/debit-notes/{debitNote}/print', [DebitNoteController::class, 'print'])->name('purchases.debit-notes.print');
        Route::get('/purchases/debit-notes/{debitNote}/pdf', [DebitNoteController::class, 'pdf'])->name('purchases.debit-notes.pdf');
        Route::get('/purchases/receipts', [PurchaseReceiptController::class, 'index'])->name('purchases.receipts.index');
        Route::get('/purchases/receipts/create', [PurchaseReceiptController::class, 'create'])->name('purchases.receipts.create');
        Route::get('/purchases/receipts/vendors/{vendor}/open-invoices', [PurchaseReceiptController::class, 'openInvoices'])->name('purchases.receipts.open-invoices');
        Route::post('/purchases/receipts', [PurchaseReceiptController::class, 'store'])->name('purchases.receipts.store');
        Route::get('/purchases/receipts/{purchaseReceipt}', [PurchaseReceiptController::class, 'show'])->name('purchases.receipts.show');
        Route::get('/purchases/receipts/{purchaseReceipt}/allocate', [PurchaseReceiptController::class, 'allocate'])->name('purchases.receipts.allocate');
        Route::post('/purchases/receipts/{purchaseReceipt}/allocate', [PurchaseReceiptController::class, 'storeAllocate'])->name('purchases.receipts.allocate.store');
        Route::post('/purchases/receipts/{purchaseReceipt}/cancel', [PurchaseReceiptController::class, 'cancel'])->name('purchases.receipts.cancel');
        Route::get('/purchases/receipts/{purchaseReceipt}/print', [PurchaseReceiptController::class, 'print'])->name('purchases.receipts.print');
        Route::get('/purchases/receipts/{purchaseReceipt}/pdf', [PurchaseReceiptController::class, 'pdf'])->name('purchases.receipts.pdf');
        Route::redirect('/purchases', '/purchases/invoices')->name('purchases.index');

        Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::get('/inventory/ledger', [InventoryController::class, 'ledger'])->name('inventory.ledger');
        Route::get('/inventory/adjustments/create', [InventoryController::class, 'createAdjustment'])->name('inventory.adjustments.create');
        Route::post('/inventory/adjustments', [InventoryController::class, 'storeAdjustment'])->name('inventory.adjustments.store');
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/sales', [ReportController::class, 'sales'])->name('reports.sales');
        Route::get('/reports/sales/export', [ReportController::class, 'exportSales'])->name('reports.sales.export');
        Route::get('/reports/purchases', [ReportController::class, 'purchases'])->name('reports.purchases');
        Route::get('/reports/purchases/export', [ReportController::class, 'exportPurchases'])->name('reports.purchases.export');
        Route::get('/reports/stock-valuation', [ReportController::class, 'stockValuation'])->name('reports.stock-valuation');
        Route::get('/reports/stock-valuation/export', [ReportController::class, 'exportStockValuation'])->name('reports.stock-valuation.export');
        Route::get('/reports/customer-outstanding', [ReportController::class, 'customerOutstanding'])->name('reports.customer-outstanding');
        Route::get('/reports/customer-outstanding/export', [ReportController::class, 'exportCustomerOutstanding'])->name('reports.customer-outstanding.export');
        Route::get('/reports/vendor-outstanding', [ReportController::class, 'vendorOutstanding'])->name('reports.vendor-outstanding');
        Route::get('/reports/vendor-outstanding/export', [ReportController::class, 'exportVendorOutstanding'])->name('reports.vendor-outstanding.export');
        Route::get('/reports/ageing', [ReportController::class, 'ageing'])->name('reports.ageing');
        Route::get('/reports/ageing/export', [ReportController::class, 'exportAgeing'])->name('reports.ageing.export');
    });
});

<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\PaymentMethodController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductImportController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('Welcome'))->name('home');

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store']);
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/users', [UserController::class, 'index'])
        ->middleware('permission:users.view,users.create,users.update,users.manage_access')
        ->name('users.index');

    Route::post('/users', [UserController::class, 'store'])->name('users.store');

    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');

    Route::put('/users/{user}/access', [UserController::class, 'updateAccess'])
        ->name('users.access.update');

    Route::middleware('permission:products.view')->group(function () {
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    });

    // FT-19: impor master barang. Permukaan baru di halaman produk, tanpa menu
    // tambahan. Otorisasi memakai `products.create` — impor memang membuat
    // produk, dan tidak ada permission baru yang dibuat.
    Route::middleware('permission:products.create')->group(function () {
        Route::get('/products/import', [ProductImportController::class, 'index'])->name('products.import.index');
        Route::get('/products/import/template', [ProductImportController::class, 'template'])->name('products.import.template');
        Route::post('/products/import', [ProductImportController::class, 'store'])->name('products.import.store');
        Route::get('/products/import/{batch}', [ProductImportController::class, 'show'])->name('products.import.show');
        Route::post('/products/import/{batch}/post', [ProductImportController::class, 'post'])->name('products.import.post');
    });

    Route::post('/products', [ProductController::class, 'store'])->name('products.store');

    Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');

    Route::delete('/products/{product}', [ProductController::class, 'destroy'])
        ->middleware('permission:products.delete')
        ->name('products.destroy');

    Route::post('/products/{product}/units', [ProductController::class, 'storeUnit'])
        ->name('products.units.store');

    Route::put('/products/{product}/units/{productUnit}', [ProductController::class, 'updateUnitPrice'])
        ->name('products.units.price');

    Route::delete('/products/{product}/units/{productUnit}', [ProductController::class, 'destroyUnit'])
        ->middleware('permission:products.update')
        ->name('products.units.destroy');

    Route::get('/categories', [CategoryController::class, 'index'])
        ->middleware('permission:categories.manage')
        ->name('categories.index');

    Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');

    Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');

    Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])
        ->middleware('permission:categories.manage')
        ->name('categories.destroy');

    Route::get('/units', [UnitController::class, 'index'])
        ->middleware('permission:units.manage')
        ->name('units.index');

    Route::post('/units', [UnitController::class, 'store'])->name('units.store');

    Route::put('/units/{unit}', [UnitController::class, 'update'])->name('units.update');

    Route::delete('/units/{unit}', [UnitController::class, 'destroy'])
        ->middleware('permission:units.manage')
        ->name('units.destroy');

    // FT-03: master pemasok dan referensi operasional (Handbook v2.0).
    // Semua aksi dilindungi satu permission `*.manage` per master, mengikuti
    // pola `categories.manage` dan `units.manage`.
    Route::middleware('permission:suppliers.manage')->group(function () {
        Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
        Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
        Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
        Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->name('suppliers.destroy');
    });

    Route::middleware('permission:accounts.manage')->group(function () {
        Route::get('/accounts', [AccountController::class, 'index'])->name('accounts.index');
        Route::post('/accounts', [AccountController::class, 'store'])->name('accounts.store');
        Route::put('/accounts/{account}', [AccountController::class, 'update'])->name('accounts.update');
        Route::delete('/accounts/{account}', [AccountController::class, 'destroy'])->name('accounts.destroy');
    });

    Route::middleware('permission:expense_categories.manage')->group(function () {
        Route::get('/expense-categories', [ExpenseCategoryController::class, 'index'])->name('expense-categories.index');
        Route::post('/expense-categories', [ExpenseCategoryController::class, 'store'])->name('expense-categories.store');
        Route::put('/expense-categories/{expenseCategory}', [ExpenseCategoryController::class, 'update'])->name('expense-categories.update');
        Route::delete('/expense-categories/{expenseCategory}', [ExpenseCategoryController::class, 'destroy'])->name('expense-categories.destroy');
    });

    Route::middleware('permission:payment_methods.manage')->group(function () {
        Route::get('/payment-methods', [PaymentMethodController::class, 'index'])->name('payment-methods.index');
        Route::post('/payment-methods', [PaymentMethodController::class, 'store'])->name('payment-methods.store');
        Route::put('/payment-methods/{paymentMethod}', [PaymentMethodController::class, 'update'])->name('payment-methods.update');
        Route::delete('/payment-methods/{paymentMethod}', [PaymentMethodController::class, 'destroy'])->name('payment-methods.destroy');
    });

    // FT-07: persediaan. Daftar dan kartu stok memakai `products.view`.
    // Inisialisasi saldo awal memakai `products.update` karena mengubah nilai
    // persediaan. Tidak ada route untuk menyesuaikan saldo, sesuai Handbook
    // v2.0 yang menghapus opname, adjustment, dan transfer.
    Route::get('/inventory', [InventoryController::class, 'index'])
        ->middleware('permission:products.view')
        ->name('inventory.index');

    Route::get('/inventory/card', [InventoryController::class, 'card'])
        ->middleware('permission:products.view')
        ->name('inventory.card');

    Route::post('/inventory/opening', [InventoryController::class, 'storeOpening'])
        ->middleware('permission:products.update')
        ->name('inventory.opening.store');

    // FT-05: pembelian satu langkah. Otorisasi memakai `purchases.manage`,
    // permission yang disetujui Owner sebagai pengecualian RBAC Handbook v2.0
    // karena tidak ada permission lama yang semantiknya sah untuk pembelian.
    Route::middleware('permission:purchases.manage')->group(function () {
        Route::get('/purchases', [PurchaseController::class, 'index'])->name('purchases.index');
        Route::post('/purchases', [PurchaseController::class, 'store'])->name('purchases.store');
    });

    // FT-10: penjualan POS. Otorisasi `sales.manage`, permission yang disetujui
    // Owner mengikuti pola `purchases.manage` FT-05.
    Route::middleware('permission:sales.manage')->group(function () {
        Route::get('/pos', [SaleController::class, 'index'])->name('sales.index');
        Route::post('/pos', [SaleController::class, 'store'])->name('sales.store');
        Route::get('/pos/idempotency/{key}', [SaleController::class, 'lookupIdempotency'])->name('sales.idempotency.show');
        Route::get('/pos/sales', [SaleController::class, 'history'])->name('sales.history');
        // Struk harus dapat dibuka kasir lain yang berizin, jadi tidak dibatasi
        // pada pembuat transaksi; business scope tetap ditegakkan di controller.
        Route::get('/pos/sales/{sale}', [SaleController::class, 'show'])->name('sales.show');
    });

    // FT-15: biaya operasional. Otorisasi `expenses.manage`, permission yang
    // disetujui Owner mengikuti pola purchases.manage dan sales.manage.
    Route::middleware('permission:expenses.manage')->group(function () {
        Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
        Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
        Route::get('/expenses/{expense}', [ExpenseController::class, 'show'])->name('expenses.show');
    });

    // FT-17: dashboard & KPI. Otorisasi `dashboard.view` yang disetujui Owner;
    // akses HPP dan margin mengikuti permission yang sama.
    Route::middleware('permission:dashboard.view')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard.index');
        Route::get('/dashboard/{indicator}', [DashboardController::class, 'drilldown'])->name('dashboard.drilldown');
    });

    // FT-18: laporan dan ekspor. Tujuh kategori Handbook v2.0 halaman 10.
    // `reports.view` untuk membaca, `reports.export` untuk menarik ke berkas;
    // keduanya hanya dipegang Owner.
    Route::middleware('permission:reports.view')->group(function () {
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/{report}', [ReportController::class, 'show'])->name('reports.show');
    });

    Route::middleware('permission:reports.export')->group(function () {
        Route::get('/reports/{report}/export', [ReportController::class, 'export'])->name('reports.export');
        Route::get('/reports/downloads/{export}', [ReportController::class, 'download'])->name('reports.download');
    });
});

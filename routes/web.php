<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ProductController;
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
});

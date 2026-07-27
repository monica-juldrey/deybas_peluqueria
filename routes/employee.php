<?php

use App\Http\Controllers\Employee\ProductController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware(['auth'])->prefix('employee')->name('employee.')->group(function () {

    Route::get('/dashboard', function () {
        return Inertia::render('Employee/Dashboard');
    })->name('dashboard');

    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
});

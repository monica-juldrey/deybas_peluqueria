<?php

use App\Http\Controllers\Admin\AdditiveController;
use App\Http\Controllers\Admin\AttentionController;
use App\Http\Controllers\Admin\AttentionServiceController;
use App\Http\Controllers\Admin\AttentionWorkflowController;
use App\Http\Controllers\Admin\ClientController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DiscountController;
use App\Http\Controllers\Admin\EmployeeBlockController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\EmployeeLoanController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PaymentMethodController;
use App\Http\Controllers\Admin\PayrollController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ServiceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {

    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::resource('employees', EmployeeController::class)->except(['show']);
    Route::resource('employee-blocks', EmployeeBlockController::class)->except(['show']);
    Route::resource('employee-loans', EmployeeLoanController::class)->except(['show']);

    Route::get('payroll', [PayrollController::class, 'index'])->name('payroll.index');
    Route::post('payroll', [PayrollController::class, 'store'])->name('payroll.store');

    Route::get('reports/billing', [ReportController::class, 'billing'])->name('reports.billing');
    Route::get('reports/billing/export', [ReportController::class, 'export'])->name('reports.billing.export');
    Route::resource('services', ServiceController::class)->except(['show']);
    Route::resource('products', ProductController::class)->except(['show']);
    Route::resource('clients', ClientController::class)->except(['show']);
    Route::resource('additives', AdditiveController::class)->except(['show']);
    Route::resource('discounts', DiscountController::class)->except(['show']);
    Route::resource('payment-methods', PaymentMethodController::class)->except(['show']);

    Route::resource('attentions', AttentionController::class);

    Route::post('attentions/{attention}/services', [AttentionServiceController::class, 'store']);
    Route::patch('attentions/{attention}/services/{attentionService}', [AttentionServiceController::class, 'update']);
    Route::delete('attentions/{attention}/services/{attentionService}', [AttentionServiceController::class, 'destroy']);

    Route::post('attentions/{attention}/services/{attentionService}/additives', [AttentionServiceController::class, 'storeAdditive']);
    Route::delete('attentions/{attention}/services/{attentionService}/additives/{additive}', [AttentionServiceController::class, 'destroyAdditive']);
    Route::post('attentions/{attention}/services/{attentionService}/discounts', [AttentionServiceController::class, 'storeDiscount']);
    Route::delete('attentions/{attention}/services/{attentionService}/discounts/{discount}', [AttentionServiceController::class, 'destroyDiscount']);

    Route::post('attentions/{attention}/start', [AttentionWorkflowController::class, 'start'])->name('attentions.start');
    Route::post('attentions/{attention}/close', [AttentionWorkflowController::class, 'close'])->name('attentions.close');
    Route::post('attentions/{attention}/pay', [AttentionWorkflowController::class, 'markPaid'])->name('attentions.pay');

    Route::post('attentions/{attention}/cancel', [AttentionController::class, 'cancel'])->name('attentions.cancel');

    Route::post('attentions/{attention}/payments', [PaymentController::class, 'store']);
    Route::delete('attentions/{attention}/payments/{payment}', [PaymentController::class, 'destroy']);
});

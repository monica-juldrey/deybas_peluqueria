<?php

use App\Http\Controllers\Employee\AttentionController;
use App\Http\Controllers\Employee\AttentionServiceController;
use App\Http\Controllers\Employee\AttentionWorkflowController;
use App\Http\Controllers\Employee\ProductController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware(['auth'])->prefix('employee')->name('employee.')->group(function () {

    Route::get('/dashboard', [AttentionController::class, 'dashboard'])->name('dashboard');

    Route::get('/products', [ProductController::class, 'index'])->name('products.index');

    Route::resource('attentions', AttentionController::class)->only(['index', 'show']);

    Route::patch('attentions/{attention}/services/{attentionService}', [AttentionServiceController::class, 'update'])->name('attentions.services.update');
    Route::post('attentions/{attention}/services/{attentionService}/additives', [AttentionServiceController::class, 'storeAdditive'])->name('attentions.services.storeAdditive');
    Route::delete('attentions/{attention}/services/{attentionService}/additives/{additive}', [AttentionServiceController::class, 'destroyAdditive'])->name('attentions.services.destroyAdditive');
    Route::post('attentions/{attention}/services/{attentionService}/discounts', [AttentionServiceController::class, 'storeDiscount'])->name('attentions.services.storeDiscount');
    Route::delete('attentions/{attention}/services/{attentionService}/discounts/{discount}', [AttentionServiceController::class, 'destroyDiscount'])->name('attentions.services.destroyDiscount');

    Route::post('attentions/{attention}/start', [AttentionWorkflowController::class, 'start'])->name('attentions.start');
    Route::post('attentions/{attention}/close', [AttentionWorkflowController::class, 'close'])->name('attentions.close');
});

<?php

use App\Modules\Accounting\Http\Controllers\AccountingController;
use App\Modules\Accounting\Http\Controllers\ProductAccountingController;
use Illuminate\Support\Facades\Route;

Route::get('/accounting', AccountingController::class)->middleware('can:finance.view')->name('accounting.index');
Route::get('/accounting/products/{product}', ProductAccountingController::class)->whereNumber('product')->middleware('can:finance.view')->name('accounting.product');

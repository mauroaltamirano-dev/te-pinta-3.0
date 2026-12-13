<?php

use App\Modules\Accounting\Http\Controllers\AccountingController;
use Illuminate\Support\Facades\Route;

Route::get('/accounting', AccountingController::class)->middleware('can:finance.view')->name('accounting.index');

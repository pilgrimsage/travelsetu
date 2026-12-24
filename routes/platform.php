<?php

use App\Http\Controllers\Platform\AccountController;
use App\Http\Controllers\Platform\AgencyController;
use App\Http\Controllers\Platform\OverviewController;
use App\Http\Controllers\Platform\PlanController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Platform admin
|--------------------------------------------------------------------------
| For the people who run TravelSetu itself. They see agencies, plans and
| subscription money, never an agency's travellers.
*/

Route::get('/', OverviewController::class)->name('home');
Route::get('agencies', [AgencyController::class, 'index'])->name('agencies.index');
Route::get('agencies/{agency}', [AgencyController::class, 'show'])->name('agencies.show');
Route::patch('agencies/{agency}', [AgencyController::class, 'update'])->name('agencies.update');
Route::post('agencies/{agency}/suspend', [AgencyController::class, 'suspend'])->name('agencies.suspend');
Route::post('agencies/{agency}/activate', [AgencyController::class, 'activate'])->name('agencies.activate');
Route::get('plans', [PlanController::class, 'index'])->name('plans.index');
Route::post('plans', [PlanController::class, 'store'])->name('plans.store');
Route::patch('plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
Route::get('account', AccountController::class)->name('account');

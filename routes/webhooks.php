<?php

use App\Http\Controllers\Webhooks\LeadWebhookController;
use App\Http\Controllers\Webhooks\MetaWebhookController;
use App\Http\Controllers\Webhooks\RazorpayWebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Webhooks
|--------------------------------------------------------------------------
| Called by other companies' servers. No session, no CSRF token. Every
| controller checks the signature before it reads anything.
*/

Route::get('webhooks/meta/{key?}', [MetaWebhookController::class, 'verify'])->name('webhooks.meta');
Route::post('webhooks/meta/{key?}', [MetaWebhookController::class, 'receive']);
Route::post('webhooks/google-leads/{key}', [LeadWebhookController::class, 'google'])->name('webhooks.google-leads');
Route::post('webhooks/leads/{key}', [LeadWebhookController::class, 'any'])->name('webhooks.leads');
Route::post('webhooks/razorpay/{key}', [RazorpayWebhookController::class, 'agency'])->name('webhooks.razorpay');
Route::post('webhooks/billing/razorpay', [RazorpayWebhookController::class, 'billing'])->name('webhooks.billing');

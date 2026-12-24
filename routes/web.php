<?php

use App\Http\Controllers\App\HomeController;
use App\Http\Controllers\Auth\EmailAddressController;
use App\Http\Controllers\Auth\InvitationController;
use App\Http\Controllers\Public\AppointmentPageController;
use App\Http\Controllers\Public\BookingPageController;
use App\Http\Controllers\Public\CardController;
use App\Http\Controllers\Public\EnquiryController;
use App\Http\Controllers\Public\ItineraryPageController;
use App\Http\Controllers\Public\LandingController;
use App\Http\Controllers\Public\PaymentPageController;
use App\Http\Controllers\Public\ReviewPageController;
use App\Http\Controllers\Public\SharedFileController;
use App\Http\Controllers\Public\TripPageController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Pages travellers and visitors can open without an account
|--------------------------------------------------------------------------
| Each link carries a long random token or a signature. The controller looks
| the token up across all agencies, then works for that one agency only.
*/

Route::get('/', LandingController::class)->name('landing');

Route::name('public.')->middleware('throttle:public')->group(function () {
    Route::get('i/{token}', [ItineraryPageController::class, 'show'])->name('itinerary');
    Route::get('i/{token}/pdf', [ItineraryPageController::class, 'pdf'])->name('itinerary.pdf');
    Route::get('pay/{token}', [PaymentPageController::class, 'show'])->name('pay');
    Route::get('pay/{token}/sandbox/{link}', [PaymentPageController::class, 'sandbox'])->name('pay.sandbox');
    Route::get('trip/{token}', [TripPageController::class, 'show'])->name('trip');
    Route::get('review/{token}', [ReviewPageController::class, 'show'])->name('review');
    Route::get('f/{key}', [EnquiryController::class, 'show'])->name('enquiry');
    Route::get('book/{key}', [BookingPageController::class, 'show'])->name('booking');
    Route::get('appointment/{token}', [AppointmentPageController::class, 'show'])->name('appointment');
    Route::get('card/{slug}', [CardController::class, 'show'])->name('card');
    Route::get('card/{slug}/contact.vcf', [CardController::class, 'contact'])->name('card.contact');
    Route::get('shared/{token}', [SharedFileController::class, 'document'])->name('document');
    Route::get('papers/{agency}/{paper}', [SharedFileController::class, 'paper'])->middleware('signed')->name('paper');
    Route::get('files/{agency}/{file}', [SharedFileController::class, 'file'])->middleware('signed')->name('file');
    Route::get('attachments/{agency}/{message}/{index}', [SharedFileController::class, 'attachment'])->whereNumber('index')->middleware('signed')->name('attachment');

    Route::middleware('throttle:public-write')->group(function () {
        Route::post('i/{token}/approve', [ItineraryPageController::class, 'approve'])->name('itinerary.approve');
        Route::post('i/{token}/change', [ItineraryPageController::class, 'change'])->name('itinerary.change');
        Route::post('pay/{token}', [PaymentPageController::class, 'pay'])->name('pay.start');
        Route::post('pay/{token}/pan', [PaymentPageController::class, 'pan'])->name('pay.pan');
        Route::post('pay/{token}/sandbox/{link}', [PaymentPageController::class, 'confirmSandbox'])->name('pay.sandbox.confirm');
        Route::post('trip/{token}/code', [TripPageController::class, 'code'])->name('trip.code');
        Route::post('trip/{token}/verify', [TripPageController::class, 'verify'])->name('trip.verify');
        Route::post('trip/{token}/sign', [TripPageController::class, 'sign'])->name('trip.sign');
        Route::post('trip/{token}/change', [TripPageController::class, 'change'])->name('trip.change');
        Route::post('trip/{token}/upload', [TripPageController::class, 'upload'])->name('trip.upload');
        Route::post('review/{token}', [ReviewPageController::class, 'store'])->name('review.store');
        Route::post('f/{key}', [EnquiryController::class, 'store'])->name('enquiry.store');
        Route::post('book/{key}', [BookingPageController::class, 'store'])->name('booking.store');
        Route::post('appointment/{token}', [AppointmentPageController::class, 'update'])->name('appointment.update');
        Route::post('card/{slug}/event', [CardController::class, 'event'])->name('card.event');
    });
});

Route::middleware('throttle:public')->group(function () {
    Route::get('invite/{token}', [InvitationController::class, 'show'])->name('invitation.show');
    Route::post('invite/{token}', [InvitationController::class, 'accept'])->middleware('throttle:public-write')->name('invitation.accept');
});

/*
|--------------------------------------------------------------------------
| Signed in
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->get('home', HomeController::class)->name('home');
Route::middleware(['auth', 'tenant', 'throttle:6,1'])->put('email/verify', EmailAddressController::class)->name('verification.address');

Route::middleware(['auth', 'verified', 'tenant'])->group(__DIR__.'/app.php');

Route::middleware(['auth', 'verified', 'can:platform'])->prefix('platform')->name('platform.')->group(__DIR__.'/platform.php');

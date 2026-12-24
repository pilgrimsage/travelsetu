<?php

use App\Http\Controllers\Account;
use App\Http\Controllers\App;
use App\Http\Controllers\Settings;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| The app an agency works in
|--------------------------------------------------------------------------
| Loaded from web.php with auth, verified and tenant. "page:leads,maker" asks
| for at least maker rights on the Leads page. "working" keeps agencies whose
| plan has ended on the billing page.
*/

// Billing and the person's own account stay open when the plan has ended.
Route::controller(App\BillingController::class)->prefix('billing')->name('billing.')->group(function () {
    Route::get('/', 'show')->name('show');
    Route::get('invoices/{invoice}', 'invoice')->name('invoice');
    Route::post('checkout', 'checkout')->name('checkout');
    Route::post('cancel', 'cancel')->name('cancel');
    Route::get('data', 'data')->middleware(['password.confirm', 'throttle:6,60'])->name('data');
    Route::get('sandbox/{invoice}', 'sandbox')->name('sandbox');
    Route::post('sandbox/{invoice}', 'confirmSandbox')->name('sandbox.confirm');
});

Route::middleware('working')->group(function () {
    Route::get('search', App\SearchController::class)->name('search');
    Route::get('notifications', [App\NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read', [App\NotificationController::class, 'read'])->name('notifications.read');
    Route::patch('preferences', App\PreferenceController::class)->name('preferences.update');
    Route::get('dashboard', App\DashboardController::class)->middleware('page:dashboard')->name('dashboard');

    /* ---------------------------------------------------------- Marketing */
    Route::controller(App\MarketingController::class)->prefix('marketing')->name('marketing.')->middleware('page:marketing')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('export', 'export')->name('export');
        Route::middleware('page:marketing,maker')->group(function () {
            Route::get('new', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::post('write', 'write')->middleware('throttle:ai')->name('write');
            Route::post('photo', 'photo')->name('photo');
            Route::post('look', 'look')->middleware('throttle:6,1')->name('look');
            Route::get('{campaign}/edit', 'edit')->name('edit');
            Route::patch('{campaign}', 'update')->name('update');
            Route::post('{campaign}/stats', 'stats')->name('stats');
            Route::post('{campaign}/practice-lead', 'practiceLead')->name('practice-lead');
        });
        Route::middleware('page:marketing,checker')->group(function () {
            Route::patch('rules/{automation}', App\AutomationController::class)->name('rule');
            Route::post('{campaign}/status', 'status')->name('status');
            Route::post('{campaign}/post', 'post')->name('post');
            Route::delete('{campaign}', 'destroy')->name('destroy');
        });
        Route::get('{campaign}', 'show')->name('show');
    });

    /* -------------------------------------------------------------- Leads */
    Route::prefix('leads')->name('leads.')->middleware('page:leads')->group(function () {
        Route::get('/', [App\LeadController::class, 'index'])->name('index');
        Route::get('check', [App\LeadController::class, 'check'])->name('check');
        Route::get('export', [App\LeadController::class, 'export'])->name('export');
        Route::get('import/sample', [App\LeadImportController::class, 'sample'])->name('import.sample');

        Route::middleware('page:leads,maker')->group(function () {
            Route::post('/', [App\LeadController::class, 'store'])->name('store');
            Route::post('import/preview', [App\LeadImportController::class, 'preview'])->name('import.preview');
            Route::post('import', [App\LeadImportController::class, 'store'])->name('import');
            Route::post('bulk', [App\LeadController::class, 'bulk'])->name('bulk');
            Route::patch('{lead}', [App\LeadController::class, 'update'])->name('update');

            Route::controller(App\LeadActionController::class)->prefix('{lead}')->group(function () {
                Route::post('lost', 'lost')->name('lost');
                Route::post('reopen', 'reopen')->name('reopen');
                Route::post('transfer', 'transfer')->name('transfer');
                Route::post('labels', 'labels')->name('labels');
                Route::post('automation', 'automation')->name('automation');
                Route::post('snooze', 'snooze')->name('snooze');
                Route::post('follow-up', 'followUp')->name('follow-up');
                Route::post('confirm', 'confirm')->name('confirm');
                Route::put('plan', 'plan')->name('plan');
                Route::delete('plan', 'resetPlan')->name('plan.reset');
                Route::post('notes', 'note')->name('notes.store');
                Route::delete('notes/{note}', 'removeNote')->name('notes.destroy');
                Route::post('events', 'event')->name('events.store');
                Route::post('events/{event}/agree', 'agree')->name('events.agree');
                Route::post('events/lock', 'lock')->name('events.lock');
            });
        });
        Route::delete('{lead}', [App\LeadController::class, 'destroy'])->middleware('page:leads,checker')->name('destroy');
        Route::get('{lead}/proof', [App\LeadActionController::class, 'proof'])->name('proof');
        Route::get('{lead}', [App\LeadController::class, 'show'])->name('show');
    });

    /* -------------------------------------------------------------- Inbox */
    Route::controller(App\InboxController::class)->prefix('inbox')->middleware('page:inbox')->group(function () {
        Route::get('/', 'index')->name('inbox');
        Route::name('inbox.')->group(function () {
            Route::get('poll', 'poll')->name('poll');
            Route::get('messages/{message}/files/{index}', 'file')->whereNumber('index')->name('file');
            Route::middleware('page:inbox,maker')->group(function () {
                Route::post('start', 'start')->name('start');
                Route::post('messages/{message}/approve', 'approveDraft')->name('draft.approve');
                Route::post('messages/{message}/retry', 'retry')->name('retry');
                Route::delete('messages/{message}', 'discardDraft')->name('draft.discard');
                Route::patch('{conversation}', 'update')->name('update');
                Route::post('{conversation}/messages', 'send')->name('send');
                Route::post('{conversation}/actions', 'action')->name('action');
                Route::post('{conversation}/suggest', 'suggest')->middleware('throttle:ai')->name('suggest');
                Route::post('{conversation}/summary', 'summary')->middleware('throttle:ai')->name('summary');
            });
            Route::patch('channels/{channel}', 'channel')->middleware('page:inbox,checker')->name('channel');
        });
    });

    /* ----------------------------------------------------------- Pipeline */
    Route::controller(App\PipelineController::class)->prefix('pipeline')->middleware('page:pipeline')->group(function () {
        Route::get('/', 'index')->name('pipeline');
        Route::post('{lead}/move', 'move')->middleware('page:pipeline,maker')->name('pipeline.move');
    });

    /* ----------------------------------------------------------- Calendar */
    Route::middleware('page:calendar')->group(function () {
        Route::get('calendar', [App\CalendarController::class, 'index'])->name('calendar');
        Route::get('appointments/slots', [App\AppointmentController::class, 'slots'])->name('appointments.slots');
        Route::middleware('page:calendar,maker')->group(function () {
            Route::post('calendar/events', [App\CalendarController::class, 'store'])->name('calendar.store');
            Route::patch('calendar/events/{event}', [App\CalendarController::class, 'update'])->name('calendar.update');
            Route::delete('calendar/events/{event}', [App\CalendarController::class, 'destroy'])->name('calendar.destroy');
            Route::post('appointments', [App\AppointmentController::class, 'store'])->middleware('feature:appointments')->name('appointments.store');
            Route::patch('appointments/{appointment}', [App\AppointmentController::class, 'update'])->name('appointments.update');
            Route::post('appointments/{appointment}/remind', [App\AppointmentController::class, 'remind'])->name('appointments.remind');
        });
    });
    // Tasks are used on the calendar, the lead page and in Team Space.
    Route::middleware('page:calendar|leads|teamspace,maker')->group(function () {
        Route::post('tasks', [App\TaskController::class, 'store'])->name('tasks.store');
        Route::patch('tasks/{task}', [App\TaskController::class, 'update'])->name('tasks.update');
        Route::delete('tasks/{task}', [App\TaskController::class, 'destroy'])->name('tasks.destroy');
    });

    /* ------------------------------------------------------- Picking lists */
    Route::controller(App\LookupController::class)->prefix('lookup')->name('lookup.')->group(function () {
        Route::get('leads', 'leads')->middleware('page:leads|itineraries|calls|teamspace')->name('leads');
        Route::get('customers', 'customers')->middleware('page:customers|aftersales|feedback')->name('customers');
        Route::get('trips', 'trips')->middleware('page:bookings|documents|payments')->name('trips');
    });

    /* -------------------------------------------------------- Itineraries */
    Route::prefix('itineraries')->name('itineraries.')->middleware('page:itineraries')->group(function () {
        Route::get('/', [App\ItineraryController::class, 'index'])->name('index');
        Route::controller(App\ItineraryTemplateController::class)->prefix('templates')->name('templates.')->group(function () {
            Route::get('{template}/download/{format}', 'download')->whereIn('format', ['pdf', 'word', 'excel'])->name('download');
            Route::middleware('page:itineraries,maker')->group(function () {
                Route::post('/', 'store')->name('store');
                Route::get('{template}', 'edit')->name('edit');
                Route::patch('{template}', 'update')->name('update');
                Route::post('{template}/duplicate', 'duplicate')->name('duplicate');
                Route::post('{template}/favourite', 'favourite')->name('favourite');
                Route::delete('{template}', 'destroy')->name('destroy');
            });
        });
        Route::controller(App\ItineraryController::class)->group(function () {
            Route::get('versions/{version}', 'show')->name('show');
            Route::get('versions/{version}/download/{format}', 'download')->whereIn('format', ['pdf', 'word', 'excel'])->name('download');
            Route::middleware('page:itineraries,maker')->group(function () {
                Route::post('start', 'start')->name('start');
                Route::post('photos', 'photo')->name('photo');
                Route::patch('versions/{version}', 'update')->name('update');
                Route::post('versions/{version}/send', 'send')->name('send');
                Route::post('versions/{version}/copy', 'copy')->name('copy');
                Route::delete('{itinerary}', 'destroy')->name('destroy');
            });
        });
    });

    /* ----------------------------------------------------------- Bookings */
    Route::controller(App\BookingController::class)->prefix('bookings')->name('bookings.')->middleware('page:bookings')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{trip}', 'show')->name('show');
        Route::get('{trip}/files/{file}', 'file')->name('files.show');
        Route::middleware('page:bookings,maker')->group(function () {
            Route::patch('{trip}', 'update')->name('update');
            Route::post('{trip}/items', 'storeItem')->name('items.store');
            Route::patch('{trip}/items/{item}', 'updateItem')->name('items.update');
            Route::delete('{trip}/items/{item}', 'destroyItem')->name('items.destroy');
            Route::post('{trip}/items/{item}/ask', 'ask')->middleware('feature:suppliers')->name('items.ask');
            Route::post('{trip}/files', 'storeFile')->name('files.store');
            Route::delete('{trip}/files/{file}', 'destroyFile')->name('files.destroy');
            Route::post('{trip}/send', 'send')->name('send');
        });
        Route::post('{trip}/cancel', 'cancel')->middleware('page:bookings,checker')->name('cancel');
    });

    /* ---------------------------------------------------------- Documents */
    Route::controller(App\DocumentController::class)->prefix('documents')->name('documents.')->middleware('page:documents')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{trip}', 'show')->name('show');
        Route::get('{trip}/papers/{document}/file', 'file')->name('file');
        Route::middleware(['page:documents,maker', 'feature:documents'])->group(function () {
            Route::post('ask', 'askMany')->name('ask.many');
            Route::patch('{trip}', 'update')->name('update');
            Route::post('{trip}/travellers', 'storeTraveller')->name('travellers.store');
            Route::patch('{trip}/travellers/{traveller}', 'updateTraveller')->name('travellers.update');
            Route::delete('{trip}/travellers/{traveller}', 'destroyTraveller')->name('travellers.destroy');
            Route::post('{trip}/travellers/{traveller}/papers', 'savePaper')->name('papers.save');
            Route::delete('{trip}/papers/{document}', 'destroyPaper')->name('papers.destroy');
            Route::post('{trip}/ask', 'ask')->name('ask');
        });
        Route::middleware(['page:documents,checker', 'feature:documents'])->group(function () {
            Route::post('{trip}/papers/{document}/review', 'review')->name('papers.review');
            Route::post('{trip}/approve', 'approve')->name('approve');
            Route::post('{trip}/send', 'send')->name('send');
        });
    });

    /* ----------------------------------------------------------- Payments */
    Route::controller(App\PaymentController::class)->prefix('payments')->name('payments.')->middleware('page:payments')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('export', 'export')->middleware('page:payments,checker')->name('export');
        Route::get('papers/{paper}', 'paper')->name('papers.show');
        Route::get('agreements/{agreement}', 'agreement')->name('agreements.show');
        Route::middleware('page:payments,checker')->group(function () {
            Route::get('style/preview', 'preview')->name('style.preview');
            Route::patch('style', 'style')->name('style');
        });
        Route::get('{trip}', 'show')->name('show');
        Route::get('{trip}/statement', 'statement')->name('statement');
        Route::middleware('page:payments,maker')->group(function () {
            Route::post('{trip}/invoices', 'storeInvoice')->name('invoices.store');
            Route::patch('invoices/{invoice}', 'updateInvoice')->name('invoices.update');
            Route::post('invoices/{invoice}/send', 'sendInvoice')->name('invoices.send');
            Route::post('invoices/{invoice}/remind', 'remind')->name('invoices.remind');
            Route::patch('{trip}/tcs', 'tcs')->name('tcs');
            Route::patch('{trip}/pan', 'pan')->name('pan');
            Route::post('{trip}/papers', 'issue')->name('papers.store');
            Route::post('{trip}/papers/send', 'sendPapers')->name('papers.send');
        });
        Route::middleware('page:payments,checker')->group(function () {
            Route::post('invoices/{invoice}/record', 'record')->name('invoices.record');
            Route::post('invoices/{invoice}/cancel', 'cancelInvoice')->name('invoices.cancel');
            Route::post('{trip}/ledger', 'storeEntry')->name('ledger.store');
            Route::delete('{trip}/ledger/{entry}', 'destroyEntry')->name('ledger.destroy');
            Route::patch('{trip}/profit', 'profit')->name('profit');
            Route::post('{trip}/profit/lines', 'storeLine')->name('profit.lines.store');
            Route::delete('{trip}/profit/lines/{line}', 'destroyLine')->name('profit.lines.destroy');
        });
    });

    /* ---------------------------------------------------------- Customers */
    Route::controller(App\CustomerController::class)->prefix('customers')->name('customers.')->middleware('page:customers')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('export', 'export')->middleware('page:customers,checker')->name('export');
        Route::get('{customer}', 'show')->name('show');
        Route::middleware('page:customers,maker')->group(function () {
            Route::post('/', 'store')->name('store');
            Route::patch('{customer}', 'update')->name('update');
            Route::post('{customer}/enquiry', 'enquiry')->name('enquiry');
            Route::post('{customer}/offer', 'offer')->name('offer');
            Route::post('{customer}/pause', 'pause')->name('pause');
            Route::post('{customer}/notes', 'note')->name('notes.store');
        });
        Route::delete('{customer}', 'destroy')->middleware('page:customers,checker')->name('destroy');
    });

    /* --------------------------------------------------------- After-sales */
    Route::controller(App\AfterSalesController::class)->prefix('after-sales')->name('aftersales.')->middleware('page:aftersales')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::middleware(['page:aftersales,maker', 'feature:aftersales'])->group(function () {
            Route::get('rules/new', 'create')->name('create');
            Route::post('rules', 'store')->name('store');
            Route::patch('rules/{rule}', 'update')->name('update');
            Route::post('rules/{rule}/submit', 'submit')->name('submit');
            Route::delete('rules/{rule}', 'destroy')->name('destroy');
            Route::post('audience', 'audience')->name('audience');
            Route::post('test', 'test')->name('test');
            Route::post('write', 'write')->middleware('throttle:ai')->name('write');
        });
        Route::post('rules/{rule}/toggle', 'toggle')->middleware(['page:aftersales,checker', 'feature:aftersales'])->name('toggle');
        Route::get('rules/{rule}', 'show')->name('show');
    });

    /* ----------------------------------------------------------- Feedback */
    Route::controller(App\FeedbackController::class)->prefix('feedback')->middleware('page:feedback')->group(function () {
        Route::get('/', 'index')->name('feedback');
        Route::name('feedback.')->middleware('page:feedback,maker')->group(function () {
            Route::post('request', 'request')->name('request');
            Route::post('referrals/{customer}', 'referral')->name('referral');
            Route::post('reviews/{review}/draft', 'draft')->middleware('throttle:ai')->name('draft');
            Route::post('reviews/{review}/reply', 'reply')->middleware('page:feedback,checker')->name('reply');
            Route::get('audience', 'audience')->middleware('page:feedback,checker')->name('audience');
        });
    });

    /* ------------------------------------------------------- Sales funnel */
    Route::controller(App\FunnelController::class)->prefix('funnel')->middleware('page:funnel')->group(function () {
        Route::get('/', 'index')->name('funnel');
        Route::put('/', 'update')->middleware('page:funnel,checker')->name('funnel.update');
    });

    Route::controller(App\CallController::class)->prefix('calls')->name('calls.')->middleware('page:calls')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{call}', 'show')->name('show');
        Route::get('{call}/recording', 'recording')->name('recording');
        Route::middleware('page:calls,maker')->group(function () {
            Route::post('/', 'store')->name('store');
            Route::post('log', 'log')->name('log');
            Route::patch('{call}', 'update')->name('update');
            Route::post('{call}/place', 'place')->name('place');
            Route::post('{call}/cancel', 'cancel')->name('cancel');
        });
        Route::post('queue', 'queue')->middleware('page:calls,checker')->name('queue');
    });

    Route::get('ai-spend', App\SpendController::class)->middleware('page:spend')->name('spend');

    /* ------------------------------------------------------------ Reports */
    Route::controller(App\ReportController::class)->prefix('reports')->middleware('page:reports')->group(function () {
        Route::get('/', 'index')->name('reports');
        Route::name('reports.')->group(function () {
            Route::get('leads', 'leads')->name('leads');
            Route::get('export/{kind}', 'export')->whereIn('kind', ['leads', 'profit', 'custom'])->middleware('page:reports,checker')->name('export');
            Route::middleware('page:reports,maker')->group(function () {
                Route::post('saved', 'save')->name('saved.store');
                Route::delete('saved/{report}', 'forget')->name('saved.destroy');
            });
        });
    });

    /* --------------------------------------------------------- Team Space */
    Route::controller(App\TeamSpaceController::class)->prefix('team-space')->middleware('page:teamspace')->group(function () {
        Route::get('/', 'index')->name('team-space');
        Route::name('team-space.')->group(function () {
            Route::get('poll', 'poll')->name('poll');
            Route::middleware('page:teamspace,maker')->group(function () {
                Route::post('channels', 'store')->name('channels.store');
                Route::post('direct/{user}', 'direct')->name('direct');
                Route::post('channels/{channel}/messages', 'post')->name('post');
                Route::post('messages/{message}/answer', 'answer')->name('answer');
            });
        });
    });

    /* ---------------------------------------------------------- Own rules */
    // Shown in Settings and on the Marketing page. The controller checks the rights, because they depend on what a rule is about.
    Route::controller(App\OwnRuleController::class)->prefix('rules')->name('rules.')->group(function () {
        Route::post('/', 'store')->name('store');
        Route::patch('{automation}', 'update')->name('update');
        Route::post('{automation}/flip', 'flip')->name('flip');
        Route::delete('{automation}', 'destroy')->name('destroy');
    });

    /* ----------------------------------------------------------- Settings */
    Route::prefix('settings')->name('settings.')->middleware('page:settings')->group(function () {
        Route::middleware('page:settings,checker')->group(function () {
            Route::patch('general', [Settings\SettingsController::class, 'update'])->name('update');
            Route::post('terms', [Settings\SettingsController::class, 'terms'])->name('terms');
            Route::patch('automations/{automation}', App\AutomationController::class)->name('automation');

            Route::post('whatsapp-wording', [Settings\IntegrationController::class, 'wording'])->name('integrations.wording');
            Route::post('integrations/{integration}', [Settings\IntegrationController::class, 'connect'])->name('integrations.connect');
            Route::post('integrations/{integration}/check', [Settings\IntegrationController::class, 'check'])->name('integrations.check');
            Route::patch('integrations/{integration}/groups', [Settings\IntegrationController::class, 'groups'])->name('integrations.groups');
            Route::patch('integrations/{integration}/new-people', [Settings\IntegrationController::class, 'newPeople'])->name('integrations.new-people');
            Route::delete('integrations/{integration}', [Settings\IntegrationController::class, 'disconnect'])->name('integrations.disconnect');

            Route::patch('ai/{service}', [Settings\AiServiceController::class, 'update'])->name('ai.update');
            Route::post('ai/{service}/check', [Settings\AiServiceController::class, 'check'])->name('ai.check');

            Route::post('prices/{item}/approve', [Settings\PriceController::class, 'approve'])->name('prices.approve');
            Route::delete('prices/{item}', [Settings\PriceController::class, 'destroy'])->name('prices.destroy');

            Route::post('team/invitations', [Settings\TeamController::class, 'invite'])->name('team.invite');
            Route::post('team/invitations/{invitation}/resend', [Settings\TeamController::class, 'resend'])->name('team.resend');
            Route::delete('team/invitations/{invitation}', [Settings\TeamController::class, 'revoke'])->name('team.revoke');
            Route::patch('team/{user}', [Settings\TeamController::class, 'update'])->name('team.update');
            Route::delete('team/{user}', [Settings\TeamController::class, 'remove'])->name('team.remove');
            Route::post('team/{user}/restore', [Settings\TeamController::class, 'restore'])->name('team.restore');
            Route::post('roles', [Settings\TeamController::class, 'storeRole'])->name('roles.store');
            Route::patch('roles/{role}', [Settings\TeamController::class, 'updateRole'])->name('roles.update');
            Route::delete('roles/{role}', [Settings\TeamController::class, 'destroyRole'])->name('roles.destroy');
        });
        Route::middleware('page:settings,maker')->group(function () {
            Route::post('prices', [Settings\PriceController::class, 'store'])->name('prices.store');
            Route::patch('prices/{item}', [Settings\PriceController::class, 'update'])->name('prices.update');
        });
        Route::get('team/{user}', [Settings\TeamController::class, 'show'])->name('team.show');
        Route::get('{tab?}', [Settings\SettingsController::class, 'show'])->name('show');
    });

    /* ------------------------------------------------------------ Account */
    Route::prefix('account')->name('account.')->group(function () {
        Route::patch('profile', [Account\ProfileController::class, 'update'])->name('profile');
        Route::post('photo', [Account\ProfileController::class, 'photo'])->name('photo');
        Route::delete('photo', [Account\ProfileController::class, 'removePhoto'])->name('photo.destroy');
        Route::delete('sessions', [Account\ProfileController::class, 'endSessions'])->name('sessions.destroy');
        Route::get('card/qr.png', [Account\BusinessController::class, 'qr'])->name('card.qr');
        Route::post('send', Account\ShareController::class)->middleware('page:inbox,maker')->name('send');

        Route::middleware('page:settings,checker')->group(function () {
            Route::patch('business', [Account\BusinessController::class, 'update'])->name('business');
            Route::post('logo', [Account\BusinessController::class, 'logo'])->name('logo');
            Route::delete('logo', [Account\BusinessController::class, 'removeLogo'])->name('logo.destroy');
            Route::patch('card', [Account\BusinessController::class, 'card'])->name('card');

            Route::post('documents', [Account\BusinessDocumentController::class, 'store'])->name('documents.store');
            Route::patch('documents/{document}', [Account\BusinessDocumentController::class, 'update'])->name('documents.update');
            Route::delete('documents/{document}', [Account\BusinessDocumentController::class, 'destroy'])->name('documents.destroy');

            Route::middleware('password.confirm')->group(function () {
                Route::post('banks', [Account\BankAccountController::class, 'store'])->name('banks.store');
                Route::patch('banks/{bank}', [Account\BankAccountController::class, 'update'])->name('banks.update');
                Route::delete('banks/{bank}', [Account\BankAccountController::class, 'destroy'])->name('banks.destroy');
            });
        });
        Route::get('banks/{bank}', [Account\BankAccountController::class, 'show'])->middleware('page:payments|settings,maker')->name('banks.show');
        Route::get('documents/{document}', [Account\BusinessDocumentController::class, 'show'])->name('documents.show');
        Route::get('{tab?}', [Account\ProfileController::class, 'show'])->name('show');
    });

    /* ----------------------------------------------- Try it without accounts */
    // Stands in for WhatsApp and the bank while no real account is connected.
    Route::controller(App\SandboxController::class)->prefix('sandbox')->name('sandbox.')->group(function () {
        Route::post('messages', 'message')->middleware('page:inbox,maker')->name('message');
        Route::post('reads', 'read')->middleware('page:inbox,maker')->name('read');
    });
});

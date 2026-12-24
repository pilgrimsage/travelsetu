<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\SubscriptionInvoice;
use App\Services\Account\DataExport;
use App\Services\Activity;
use App\Services\Billing\BillingDesk;
use App\Services\Billing\PlanCatalogue;
use App\Support\Download;
use App\Support\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * What the agency pays TravelSetu. This stays open when the plan has ended, so
 * the owner can always pay and continue.
 */
class BillingController extends Controller
{
    public function __construct(private readonly BillingDesk $billing) {}

    public function show(PlanCatalogue $catalogue): Response
    {
        return Inertia::render('billing/Index', [
            'desk' => fn () => $catalogue->desk($this->billing),
            'invoices' => fn () => SubscriptionInvoice::query()->with('plan')->where('status', '<>', 'void')->latest('id')->limit(36)->get()->map($catalogue->invoice(...)),
            'owner' => agency()->owner?->only(['name', 'email']),
        ]);
    }

    /** Make the bill for a plan and open the page to pay it. */
    public function checkout(Request $request): SymfonyResponse
    {
        $this->mustBeOwner($request);
        $data = $request->validate(['plan' => ['required', Rule::exists('plans', 'code')], 'cycle' => ['required', Rule::in(['monthly', 'yearly'])]]);
        $plan = Plan::query()->where('code', $data['plan'])->firstOrFail();
        abort_unless($plan->is_public || $plan->id === agency()->plan_id, 404);

        $invoice = $this->billing->checkout($plan, $data['cycle'], $request->user());
        Activity::log('billing.checkout', "{$request->user()->name} opened the payment page for {$plan->name}.", $invoice);

        return Inertia::location($invoice->checkout_url);
    }

    public function cancel(Request $request): RedirectResponse
    {
        $this->mustBeOwner($request);
        $cancel = $request->validate(['cancel' => ['required', 'boolean']])['cancel'];
        $this->billing->cancelAtPeriodEnd((bool) $cancel);
        Activity::log('billing.cancel', $request->user()->name.($cancel ? ' cancelled the plan at the end of the period.' : ' kept the plan.'));

        return $this->done($cancel ? 'Your plan ends on its last paid day. You can change your mind until then.' : 'Good. Your plan continues.');
    }

    public function invoice(Request $request, SubscriptionInvoice $invoice): HttpResponse
    {
        abort_unless($request->user()->canOpen('settings'), 403);

        return Download::pdf(Pdf::render('pdf.subscription', ['invoice' => $invoice->load('plan'), 'seller' => config('travelsetu.billing.seller')]), "{$invoice->number}.pdf");
    }

    /** Everything the agency has here, to take along. Works after the plan has ended too. */
    public function data(Request $request, DataExport $export): BinaryFileResponse
    {
        $this->mustBeOwner($request);
        Activity::log('data.exported', "{$request->user()->name} downloaded all data of the agency.");

        return response()->download($export->make(), Str::slug(agency()->name).'-'.agency()->today()->toDateString().'.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    /** Stands in for the payment page while no real gateway is set up. */
    public function sandbox(Request $request, SubscriptionInvoice $invoice, PlanCatalogue $catalogue): Response
    {
        $this->mustBeSandbox($request, $invoice);

        return Inertia::render('billing/Sandbox', ['invoice' => $catalogue->invoice($invoice->load('plan'))]);
    }

    public function confirmSandbox(Request $request, SubscriptionInvoice $invoice): RedirectResponse
    {
        $this->mustBeSandbox($request, $invoice);
        $this->billing->markPaid($invoice, 'sandbox', 'sandbox_'.$invoice->number);

        return redirect()->route('billing.show')->with('success', "Paid. You are on {$invoice->plan->name}.");
    }

    private function mustBeOwner(Request $request): void
    {
        abort_unless($request->user()->isOwner(), 403, 'Only the owner can change the plan.');
    }

    private function mustBeSandbox(Request $request, SubscriptionInvoice $invoice): void
    {
        $this->mustBeOwner($request);
        abort_unless($invoice->gateway === 'sandbox' && config('travelsetu.billing.driver') === 'sandbox', 404);
    }
}

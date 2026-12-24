@extends('pdf.layout')
@section('title', $invoice->number)
@section('body')
<table>
    <tr>
        <td><h1 style="font-size: 22pt">{{ $seller['name'] }}</h1>
            @if ($seller['address'])<p class="muted">{{ $seller['address'] }}</p>@endif
            @if ($seller['gstin'])<p class="muted">GSTIN {{ $seller['gstin'] }}</p>@endif
            @if ($seller['email'])<p class="muted">{{ $seller['email'] }}</p>@endif
        </td>
        <td class="right"><p class="bold" style="font-size: 12pt">{{ $invoice->status === 'paid' ? 'Receipt' : 'Bill' }}</p><p>{{ $invoice->number }}</p><p class="muted">{{ $invoice->created_at->setTimezone(agency()->timezone)->format('j M Y') }}</p></td>
    </tr>
</table>
<p class="muted" style="margin-top: 26pt">For</p>
<p class="bold">{{ agency()->name }}</p>
@foreach (agency()->addressLines() as $line)<p>{{ $line }}</p>@endforeach
@if (agency()->gstin)<p>GSTIN {{ agency()->gstin }}</p>@endif
<table style="margin-top: 24pt">
    <tr style="border-bottom: 0.5pt solid #DCE6E0"><th style="padding: 6pt 0">Plan</th><th style="padding: 6pt 0">From</th><th style="padding: 6pt 0">Until</th><th class="right" style="padding: 6pt 0">Amount</th></tr>
    <tr style="border-bottom: 0.5pt solid #DCE6E0"><td style="padding: 9pt 0">{{ $invoice->plan->name }}, {{ $invoice->cycle === 'yearly' ? 'one year' : 'one month' }}</td><td style="padding: 9pt 0">{{ $invoice->period_start->format('j M Y') }}</td><td style="padding: 9pt 0">{{ $invoice->period_end->subDay()->format('j M Y') }}</td><td class="right" style="padding: 9pt 0">{{ agency()->money($invoice->price(), $invoice->plan->currency) }}</td></tr>
    @if ($invoice->credit > 0)<tr><td colspan="3" class="right" style="padding: 9pt 12pt 0 0">Unused days of the plan before</td><td class="right" style="padding: 9pt 0 0">{{ agency()->money(-$invoice->credit, $invoice->plan->currency) }}</td></tr>@endif
    @if ($invoice->tax > 0)<tr><td colspan="3" class="right" style="padding: 9pt 12pt 0 0">GST {{ rtrim(rtrim(number_format($invoice->tax_percent, 2), '0'), '.') }}%</td><td class="right" style="padding: 9pt 0 0">{{ agency()->money($invoice->tax, $invoice->plan->currency) }}</td></tr>@endif
    <tr><td colspan="3" class="right bold" style="padding: 9pt 12pt 0 0">Total</td><td class="right bold" style="padding: 9pt 0 0">{{ agency()->money($invoice->total(), $invoice->plan->currency) }}</td></tr>
</table>
<p style="margin-top: 22pt">{{ $invoice->status === 'paid' ? 'Paid on '.$invoice->paid_at->setTimezone(agency()->timezone)->format('j M Y').'. Thank you.' : 'To be paid by '.$invoice->due_on->format('j M Y').'.' }}</p>
@endsection

@extends('pdf.layout')
@section('title', "Record for {$lead->ref}")
@section('css')
h1 { font-size: 24pt; color: #0B3B2F; }
h2 { font-size: 12pt; margin: 18pt 0 6pt; }
.rows td { padding: 6pt 8pt 6pt 0; border-bottom: .5pt solid #E4ECE7; }
.rows td:first-child { width: 92pt; color: #6E7873; font-size: 8.5pt; }
.agreed { color: #127A5E; font-weight: bold; font-size: 8pt; }
@endsection
@section('body')
<div class="footer"><table><tr><td>{{ agency()->name }}, made on {{ agency()->now()->format('j M Y, H:i') }}</td><td class="right">{{ $lead->ref }}, page <span class="page-number"></span></td></tr></table></div>
<h1>Record of {{ $lead->name }}</h1>
<p class="muted">Enquiry {{ $lead->ref }}, {{ $lead->destination ?: 'destination not set' }}@if ($lead->travel_date), travel date {{ $lead->travel_date->format('j M Y') }}@endif.</p>
<h2>What was agreed</h2>
<table class="rows">
    @forelse ($agreed as $event)<tr><td>{{ $event->happened_at->setTimezone(agency()->timezone)->format('j M Y, H:i') }}</td><td><span class="bold">{{ $event->title }}</span><br>{{ $event->body }}</td></tr>
    @empty<tr><td colspan="2">Nothing is marked as agreed.</td></tr>@endforelse
</table>
<h2>Money</h2>
<table class="rows">
    @forelse ($payments as $payment)<tr><td>{{ $payment->paid_at->setTimezone(agency()->timezone)->format('j M Y, H:i') }}</td><td>{{ agency()->money($payment->amount, $payment->currency) }} for {{ $payment->invoice->number }}, {{ $payment->invoice->title }}</td></tr>
    @empty<tr><td colspan="2">No payment is on record.</td></tr>@endforelse
</table>
<h2>Everything that happened</h2>
<table class="rows">
    @foreach ($events as $event)<tr><td>{{ $event->happened_at->setTimezone(agency()->timezone)->format('j M Y, H:i') }}</td><td><span class="bold">{{ $event->title }}</span>@if ($event->is_agreed) <span class="agreed">Agreed</span>@endif<br>{{ \Illuminate\Support\Str::limit((string) $event->body, 500) }}@if ($event->locked_at)<br><span class="small muted">Locked on {{ $event->locked_at->setTimezone(agency()->timezone)->format('j M Y, H:i') }}</span>@endif</td></tr>@endforeach
</table>
@endsection

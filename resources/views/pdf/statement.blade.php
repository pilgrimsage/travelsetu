@extends('pdf.layout')
@php
    $agency = agency();
    $accent = preg_match('/^#[0-9a-fA-F]{6}$/', $look['accent'] ?? '') ? $look['accent'] : '#0F5140';
    $date = fn (string $value) => \Carbon\CarbonImmutable::parse($value)->format('j M Y');
@endphp
@section('title', "Account statement {$trip->ref}")
@section('css')
.head { padding-bottom: 12pt; border-bottom: 2pt solid {{ $accent }}; }
h1 { font-size: 24pt; color: {{ $accent }}; }
.logo { max-height: 42pt; max-width: 150pt; }
.lines { margin-top: 16pt; }
.lines th { font-size: 8pt; text-align: left; padding: 7pt 8pt; background: #EDF8F3; border-bottom: .8pt solid {{ $accent }}; }
.lines td { padding: 7pt 8pt; border-bottom: .5pt solid #E4ECE7; }
@endsection
@section('body')
<div class="footer"><table><tr><td>{{ $look['footer'] ?? '' }}@if (agency()->showsBadge())<div>Made with {{ config('app.name') }}</div>@endif</td><td class="right">{{ $trip->ref }}, page <span class="page-number"></span></td></tr></table></div>
<div class="head"><table><tr>
    <td>@if ($logo)<img class="logo" src="{{ $logo }}"><br>@endif<span class="bold" style="font-size:12pt">{{ $agency->name }}</span><br><span class="small">{{ implode(', ', $agency->addressLines()) }}@if ($agency->gstin)<br>GSTIN {{ $agency->gstin }}@endif</span></td>
    <td class="right"><h1>Account statement</h1><span class="small">{{ $agency->today()->format('j M Y') }}</span></td>
</tr></table></div>
<p style="margin-top:14pt"><span class="bold">{{ $trip->customer->name }}</span><br>{{ $trip->title }}, {{ $trip->starts_on->format('j M Y') }} to {{ $trip->ends_on->format('j M Y') }}. Booking {{ $trip->ref }}</p>
<table class="lines">
    <tr><th>Date</th><th>What happened</th><th style="text-align:right">Charged</th><th style="text-align:right">Received or taken off</th><th style="text-align:right">Still owed</th></tr>
    @foreach ($lines as $line)
        <tr><td>{{ $date($line['date']) }}</td><td>{{ $line['text'] }}@if ($line['tag'])<br><span class="small muted">{{ $line['tag'] }}{{ $line['by_hand'] ? ', added by hand' : '' }}</span>@endif</td><td class="right">{{ $line['debit'] ? $money($line['debit']) : '' }}</td><td class="right">{{ $line['credit'] ? $money($line['credit']) : '' }}</td><td class="right">{{ $money($line['balance']) }}</td></tr>
    @endforeach
    <tr><td></td><td class="bold">{{ $summary['balance'] > 0 ? 'Still to pay' : ($summary['balance'] < 0 ? 'To give back' : 'Settled') }}</td><td></td><td></td><td class="right bold" style="font-size:12pt">{{ $money(abs($summary['balance'])) }}</td></tr>
</table>
@if ($summary['next_due'])<p class="small muted" style="margin-top:10pt">Next payment: {{ $money($summary['next_due']['amount']) }}, due {{ $summary['next_due']['due_on'] ? $date($summary['next_due']['due_on']) : 'soon' }}.</p>@endif
@endsection

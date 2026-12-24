@extends('pdf.layout')
@php
    $invoice = $agreement->invoice;
    $zone = agency()->timezone;
    $device = $agreement->device;
@endphp
@section('title', "Agreement for {$invoice->number}")
@section('css')
h1 { font-size: 24pt; color: #0B3B2F; }
.facts td { padding: 6pt 8pt 6pt 0; border-bottom: .5pt solid #E4ECE7; }
.facts td:first-child { width: 34%; color: #6E7873; }
@endsection
@section('body')
<div class="footer">{{ agency()->name }}. Record {{ $agreement->id }}. Fingerprint {{ $agreement->checksum }}</div>
<h1>Payment agreement</h1>
<p class="muted">Saved before the payment was made. It shows what {{ $agreement->name }} saw and agreed to.</p>
<table class="facts" style="margin-top:14pt">
    <tr><td>Name typed by the traveller</td><td class="bold">{{ $agreement->name }}</td></tr>
    <tr><td>Agreed on</td><td>{{ $agreement->agreed_at->setTimezone($zone)->format('j M Y, H:i:s') }} ({{ $zone }})</td></tr>
    <tr><td>Invoice</td><td>{{ $invoice->number }}, {{ $invoice->title }}</td></tr>
    <tr><td>Amount</td><td class="bold">{{ agency()->money($agreement->amount, $invoice->currency) }}</td></tr>
    <tr><td>Way of paying</td><td>{{ \App\Services\Payments\Cashier::METHODS[$agreement->method] ?? 'Not chosen' }}</td></tr>
    <tr><td>Terms version</td><td>{{ $agreement->termsVersion?->version }}</td></tr>
    <tr><td>IP address</td><td>{{ $agreement->ip }}</td></tr>
    <tr><td>Device</td><td>{{ implode(', ', array_filter([$device['platform'] ?? null, $device['screen'] ?? null, $device['language'] ?? null, $device['timezone'] ?? null])) ?: 'Not shared' }}</td></tr>
    <tr><td>Browser</td><td class="small">{{ $agreement->user_agent }}</td></tr>
    <tr><td>Record check</td><td>{{ $intact ? 'Unchanged since it was saved' : 'WARNING: this record does not match its fingerprint' }}</td></tr>
</table>
<h3 style="margin:18pt 0 6pt">Terms shown on the page</h3>
<ol>@foreach ($agreement->terms as $line)<li style="margin-bottom:4pt">{{ $line }}</li>@endforeach</ol>
@endsection

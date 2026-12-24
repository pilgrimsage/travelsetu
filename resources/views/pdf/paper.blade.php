@extends('pdf.layout')
@php
    use Carbon\CarbonImmutable;
    $look = $data['look'];
    $accent = preg_match('/^#[0-9a-fA-F]{6}$/', $look['accent'] ?? '') ? $look['accent'] : '#0F5140';
    $style = $look['look'] ?? 'classic';
    $date = fn (?string $value) => $value ? CarbonImmutable::parse($value)->format('j M Y') : '';
    $isVoucher = $paper->kind === 'voucher';
    $filled = in_array($style, ['bold', 'duotone'], true);
@endphp
@section('title', "{$title} {$paper->number}")
@section('css')
.head { {{ $filled ? "background: {$accent}; color: #fff; padding: 16pt 18pt; border-radius: 8pt;" : ($style === 'minimal' ? 'padding-bottom: 10pt;' : "padding-bottom: 12pt; border-bottom: 2pt solid {$accent};") }} }
.head h1 { font-size: 24pt; line-height: 1.1; {{ $filled ? '' : "color: {$accent};" }} }
.logo { max-height: 42pt; max-width: 150pt; }
.block { margin-top: 16pt; }
.label { font-size: 7.5pt; color: #6E7873; margin-bottom: 2pt; }
.lines th { font-size: 8pt; text-align: left; padding: 7pt 8pt; background: {{ $style === 'minimal' ? '#fff' : ($style === 'duotone' ? '#FFE3DB' : '#EDF8F3') }}; border-bottom: .8pt solid {{ $accent }}; }
.lines td { padding: 7pt 8pt; border-bottom: .5pt solid #E4ECE7; }
.total td { font-weight: bold; font-size: 11.5pt; border-bottom: 0; border-top: 1pt solid {{ $accent }}; }
.box { background: #F3F8F5; border-radius: 6pt; padding: 9pt 11pt; }
ol { margin: 4pt 0 0; padding-left: 14pt; }
@endsection
@section('body')
<div class="footer"><table><tr><td>{{ $look['footer'] ?? '' }}@if (agency()->showsBadge())<div>Made with {{ config('app.name') }}</div>@endif</td><td class="right">{{ $paper->number }}, page <span class="page-number"></span></td></tr></table></div>

<div class="head"><table><tr>
    <td>@if ($logo)<img class="logo" src="{{ $logo }}"><br>@endif<span class="bold" style="font-size:12pt">{{ $data['agency']['name'] }}</span><br>
        <span class="small">{{ implode(', ', $data['agency']['address']) }}<br>{{ implode(', ', array_filter([$data['agency']['phone'], $data['agency']['email']])) }}@if ($data['agency']['gstin'])<br>GSTIN {{ $data['agency']['gstin'] }}@endif</span></td>
    <td class="right"><h1>{{ $title }}</h1><span class="bold">{{ $paper->number }}</span><br><span class="small">{{ $paper->issued_on->format('j M Y') }}</span></td>
</tr></table></div>

<table class="block"><tr>
    <td style="width:50%"><div class="label">{{ $isVoucher ? 'Booked for' : 'Billed to' }}</div><span class="bold">{{ $data['customer']['name'] }}</span><br>
        {{ implode(', ', $data['customer']['address']) }}@if ($data['customer']['address'])<br>@endif{{ implode(', ', array_filter([$data['customer']['phone'], $data['customer']['email']])) }}@if ($data['customer']['gstin'])<br>GSTIN {{ $data['customer']['gstin'] }}@endif
@if ($pan = $paper->pan())<br>PAN {{ $pan }}@endif</td>
    <td><div class="label">Trip</div><span class="bold">{{ $data['trip']['title'] }}</span><br>{{ $date($data['trip']['starts_on']) }} to {{ $date($data['trip']['ends_on']) }}, {{ $data['trip']['duration'] }}<br>{{ $data['trip']['adults'] }} adults{{ $data['trip']['children'] ? ", {$data['trip']['children']} children" : '' }}. Booking {{ $data['trip']['ref'] }}</td>
</tr></table>

@if ($isVoucher)
    <table class="lines block">
        <tr><th>Service</th><th>Date</th><th>Status</th><th>Reference</th></tr>
        @foreach ($data['items'] as $item)
            <tr><td><span class="small muted">{{ $item['kind'] }}</span><br>{{ $item['name'] }}</td><td>{{ $date($item['date']) }}</td><td>{{ $item['status'] }}</td><td>{{ $item['reference'] ?: '' }}</td></tr>
        @endforeach
    </table>
    @if ($data['trip']['travellers'])<div class="block"><div class="label">Travellers</div>{{ implode(', ', $data['trip']['travellers']) }}</div>@endif
@endif

<table class="lines block">
    <tr><th>Description</th>@if ($paper->kind === 'tax_invoice' && $data['tax']['sac'])<th>SAC</th>@endif<th class="right" style="text-align:right">Amount</th></tr>
    @foreach ($data['lines'] as $line)
        <tr><td>{{ $line['label'] }}</td>@if ($paper->kind === 'tax_invoice' && $data['tax']['sac'])<td>{{ $loop->first ? $data['tax']['sac'] : '' }}</td>@endif<td class="right">{{ $money($line['amount']) }}</td></tr>
    @endforeach
</table>
<table class="keep"><tr><td style="width:50%"></td><td><table class="lines">
    @if ($paper->kind === 'tax_invoice' && $data['tax']['lines'])
        <tr><td>Taxable value</td><td class="right">{{ $money($data['tax']['taxable']) }}</td></tr>
        @foreach ($data['tax']['lines'] as $line)<tr><td>{{ $line['label'] }} {{ rtrim(rtrim(number_format($line['percent'], 2), '0'), '.') }}%</td><td class="right">{{ $money($line['amount']) }}</td></tr>@endforeach
    @endif
    @if ($tcs = $data['tcs'] ?? null)
        <tr><td>{{ $paper->kind === 'tax_invoice' && $data['tax']['lines'] ? 'Price with GST' : 'Price' }}</td><td class="right">{{ $money($data['total'] - $tcs['amount']) }}</td></tr>
        <tr><td>TCS {{ $tcs['rate'] }}</td><td class="right">{{ $money($tcs['amount']) }}</td></tr>
    @endif
    <tr class="total"><td>Total</td><td class="right">{{ $money($data['total']) }}</td></tr>
    <tr><td>Paid</td><td class="right">{{ $money($data['paid']) }}</td></tr>
    <tr><td class="bold">Balance</td><td class="right bold">{{ $money($data['balance']) }}</td></tr>
</table></td></tr></table>
@if ($paper->kind === 'tax_invoice' && $data['tax']['place_of_supply'])<p class="small muted">Place of supply: {{ $data['tax']['place_of_supply'] }}. Prices include GST.</p>@endif
@if ($data['tcs'] ?? null)<p class="small muted" style="padding-top:6pt">TCS is income tax collected at source under {{ $data['tcs']['law'] }}. It is paid to the government in your name and counts in your income tax return.</p>@endif

@if ($data['payments'])
    <div class="block keep"><div class="label">Payments received</div><table class="lines">
        @foreach ($data['payments'] as $payment)<tr><td>{{ $date($payment['date']) }}</td><td>{{ $payment['method'] }}</td><td>{{ $payment['reference'] }}</td><td class="right">{{ $money($payment['amount']) }}</td></tr>@endforeach
    </table></div>
@endif
@if ($data['due'])
    <div class="block box keep"><span class="bold">Still to pay</span><br>@foreach ($data['due'] as $due){{ $due['label'] }}: {{ $money($due['amount']) }}, due {{ $date($due['due_on']) }}<br>@endforeach<span class="small muted">{{ $data['terms_line'] }}</span></div>
@endif
@unless ($paper->kind === 'tax_invoice')
    <div class="block keep"><div class="label">Terms</div><ol class="small">@foreach ($data['terms'] as $term)<li>{{ $term }}</li>@endforeach</ol></div>
@endunless
@if ($look['signature'] ?? '')<div class="block right keep"><span class="serif" style="font-size:15pt">{{ $look['signature'] }}</span><br><span class="small muted">For {{ $data['agency']['name'] }}</span></div>@endif
@endsection

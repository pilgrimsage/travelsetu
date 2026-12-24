@extends('pdf.layout')
@php
    $isDark = $doc['design'] === 'luxury';
    $isPlain = in_array($doc['design'], ['compact', 'minimal'], true);
    $dayPerPage = $doc['design'] === 'journal';
    $agency = $doc['agency'];
    $show = $doc['sections'];
@endphp
@section('title', $doc['title'])
@section('css')
.cover { background: {{ $look['to'] }}; color: #fff; border-radius: 10pt; }
.cover-photo { height: 250pt; overflow: hidden; border-radius: 10pt 10pt 0 0; background-position: center; background-size: cover; }
.cover-text { padding: {{ $isPlain ? '18pt 22pt' : '26pt 26pt' }}; }
.cover h1 { font-size: {{ $isPlain ? '26pt' : '36pt' }}; line-height: 1.1; margin: 6pt 0 4pt; }
.eyebrow { font-size: 8pt; letter-spacing: 1.2pt; text-transform: uppercase; opacity: .8; }
.who { margin-top: 16pt; }
.who td { width: 33%; font-size: 10pt; }
.who b { display: block; font-size: 7.5pt; font-weight: normal; opacity: .75; }
h2 { font-family: 'Serif Display', 'Inter', serif; font-weight: normal; font-size: 19pt; color: {{ $isDark ? '#3A2E1E' : $look['to'] }}; margin: 20pt 0 8pt; }
.facts td { width: 33.3%; padding: 7pt 8pt 7pt 0; border-bottom: .5pt solid #E4ECE7; }
.facts span { display: block; font-size: 7.5pt; color: #6E7873; }
.day { margin-bottom: 12pt; }
.day-number { font-size: 8pt; font-weight: bold; color: {{ $look['from'] }}; }
.day h3 { font-size: 13pt; margin: 1pt 0 2pt; }
.day-photo { height: 190pt; overflow: hidden; border-radius: 8pt; margin: 6pt 0 8pt; }
.day-photo img { width: 100%; }
ul { margin: 4pt 0 0; padding: 0 0 0 11pt; }
li { margin-bottom: 3pt; }
.tip { background: #F3F8F5; border-radius: 6pt; padding: 6pt 9pt; margin-top: 6pt; }
.grid th { font-size: 8pt; color: #48544E; background: #EDF8F3; padding: 6pt 8pt; font-weight: bold; }
.grid td { padding: 6pt 8pt; border-bottom: .5pt solid #E4ECE7; font-size: 9pt; }
.price { background: #F3F8F5; border-radius: 8pt; }
.price td { padding: 12pt 14pt; }
.price .big { font-size: 18pt; font-weight: bold; color: {{ $look['to'] }}; }
@endsection
@section('body')
@if ($doc['footer']['every_page'])
<div class="footer"><table><tr>
    <td>{{ implode(', ', array_filter([$agency['name'], $agency['phone'], $agency['email'], $agency['website']])) }}@if ($agency['gstin']), GSTIN {{ $agency['gstin'] }}@endif</td>
    @if ($doc['footer']['page_numbers'])<td class="right" style="width:60pt">Page <span class="page-number"></span></td>@endif
</tr></table></div>
@endif

<div class="cover">
    @if ($doc['cover'] && ! $isPlain)<div class="cover-photo"><img src="{{ $doc['cover'] }}" style="width:100%"></div>@endif
    <div class="cover-text">
        <div class="eyebrow">{{ $agency['name'] }}</div>
        <h1>{{ $doc['title'] }}</h1>
        <div>{{ $doc['duration'] }}@if ($doc['route']). {{ $doc['route'] }}@endif</div>
        <table class="who"><tr>
            @if ($doc['prepared_for'])<td><b>Prepared for</b>{{ $doc['prepared_for'] }}</td>@endif
            @if ($doc['travel_date'])<td><b>Travel date</b>{{ $doc['travel_date'] }}</td>@endif
            @if ($doc['people'])<td><b>Travellers</b>{{ $doc['people'] }}</td>@endif
        </tr></table>
    </div>
</div>

@if ($doc['about'])<h2>About us</h2><p>{{ $doc['about'] }}</p>@endif
@if ($doc['highlights'])
    <h2>Trip highlights</h2>
    @foreach ($doc['highlights'] as $row)<p style="margin-bottom:5pt"><b>{{ $row['title'] }}.</b> {{ $row['text'] }}</p>@endforeach
@endif

@if ($show['overview'])
    <div class="keep">
    <h2>Trip overview</h2>
    <table class="facts">
        @foreach (array_chunk($doc['overview'], 3) as $row)
            <tr>@foreach ($row as $fact)<td><span>{{ $fact['label'] }}</span>{{ $fact['value'] }}</td>@endforeach</tr>
        @endforeach
    </table>
    </div>
@endif

@if ($show['days'])
    @unless ($dayPerPage)<h2>Day by day</h2>@endunless
    @foreach ($doc['days'] as $day)
        <div class="day keep" @if ($dayPerPage) style="page-break-before: always" @endif>
            <div class="day-number">Day {{ $day['number'] }}</div>
            @if ($dayPerPage)<h1 style="font-size:24pt;line-height:1.15;margin:2pt 0">{{ $day['title'] }}</h1>@else<h3>{{ $day['title'] }}</h3>@endif
            @if ($day['drive'])<div class="muted small">{{ $day['drive'] }}</div>@endif
            @if ($day['photo'] && ! $isPlain)<div class="day-photo"><img src="{{ $day['photo'] }}"></div>@endif
            @php
                $tips = array_filter($day['lines'], fn ($line) => $line['is_tip']);
            @endphp
            <ul>
                @foreach ($day['lines'] as $line)
                    @continue($line['is_tip'])
                    <li>@if ($line['label'])<b>{{ $line['label'] }}:</b> @endif{{ $line['text'] }}</li>
                @endforeach
            </ul>
            @foreach ($tips as $line)<div class="tip"><b>{{ $line['label'] }}:</b> {{ $line['text'] }}</div>@endforeach
        </div>
    @endforeach
@endif

@if ($dayPerPage)<div style="page-break-before: always"></div>@endif

@if ($show['hotels'] && $doc['hotels']['rows'])
    <div class="keep">
    <h2>Where you stay</h2>
    <table class="grid">
        <tr><th>Destination</th><th>Nights</th>@foreach ($doc['hotels']['columns'] as $column)<th>{{ $column }}</th>@endforeach</tr>
        @foreach ($doc['hotels']['rows'] as $row)
            <tr><td class="bold">{{ $row['town'] }}</td><td>{{ $row['nights'] }}</td>@foreach ($row['cells'] as $cell)<td>{{ $cell }}</td>@endforeach</tr>
        @endforeach
    </table>
    <p class="muted small" style="margin-top:5pt">You will stay in these or similar hotels.</p>
    </div>
@endif

@if ($show['included'])
    <div class="keep"><h2>What is included</h2><ul>@foreach ($doc['included'] as $item)<li>{{ $item }}</li>@endforeach</ul></div>
    @if ($doc['excluded'])<div class="keep"><h2>What is not included</h2><ul>@foreach ($doc['excluded'] as $item)<li>{{ $item }}</li>@endforeach</ul></div>@endif
@endif

@if ($show['price'])
    <div class="keep">
    <h2>Your package</h2>
    <table class="price"><tr>
        <td><div class="muted small">Per person</div><div class="big">{{ $doc['price']['per_person'] }}</div>@if ($doc['price']['was'])<div class="muted small">was {{ $doc['price']['was'] }}</div>@endif</td>
        @if ($doc['price']['total'])<td><div class="muted small">Total for {{ $doc['price']['people'] }}</div><div class="big">{{ $doc['price']['total'] }}</div>@if ($doc['price']['saving'])<div class="muted small">you save {{ $doc['price']['saving'] }}</div>@endif</td>@endif
    </tr></table>
    <p class="muted small" style="margin-top:5pt">{{ $doc['footer']['text'] }}@if ($doc['price']['valid_until']) This price is valid until {{ $doc['price']['valid_until'] }}.@endif</p>
    </div>
@endif

@if ($show['notes'] && $doc['notes'])
    <div class="keep"><h2>Important notes</h2><ul>@foreach ($doc['notes'] as $item)<li>{{ $item }}</li>@endforeach</ul></div>
@endif

<div class="keep" style="margin-top:24pt">
    <p class="serif" style="font-size:17pt">{{ $doc['closing'] }}</p>
    <p class="muted small">{{ implode(', ', array_filter([$agency['name'], $agency['address'], $agency['phone'], $agency['email'], $agency['website']])) }}</p>
    @if (agency()->showsBadge())<p class="muted small" style="margin-top:4pt">Made with {{ config('app.name') }}</p>@endif
</div>
@endsection

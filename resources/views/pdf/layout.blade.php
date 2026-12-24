<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>@yield('title')</title>
<style>
@font-face { font-family: 'Inter'; font-weight: normal; src: url('{{ resource_path('fonts/Inter-Regular.ttf') }}') format('truetype'); }
@font-face { font-family: 'Inter'; font-weight: bold; src: url('{{ resource_path('fonts/Inter-SemiBold.ttf') }}') format('truetype'); }
@font-face { font-family: 'Serif Display'; font-weight: normal; src: url('{{ resource_path('fonts/InstrumentSerif-Regular.ttf') }}') format('truetype'); }
@page { margin: 16mm 15mm 22mm; }
* { box-sizing: border-box; }
body { font-family: 'Inter', sans-serif; font-size: 10pt; line-height: 1.5; color: #0E1A15; margin: 0; }
h1, h2, h3, h4, p { margin: 0; }
h1, .serif { font-family: 'Serif Display', 'Inter', serif; font-weight: normal; }
table { width: 100%; border-collapse: collapse; }
td, th { text-align: left; vertical-align: top; padding: 0; }
.muted { color: #6E7873; }
.small { font-size: 8pt; }
.right { text-align: right; }
.bold { font-weight: bold; }
.keep { page-break-inside: avoid; }
.footer { position: fixed; bottom: -14mm; left: 0; right: 0; font-size: 7.5pt; color: #6E7873; border-top: 0.5pt solid #DCE6E0; padding-top: 5pt; }
.page-number:after { content: counter(page); }
@yield('css')
</style>
</head>
<body>
@yield('body')
</body>
</html>

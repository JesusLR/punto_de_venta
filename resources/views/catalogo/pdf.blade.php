<!DOCTYPE html>
<html lang="es"><head><meta charset="UTF-8"><title>Catálogo - {{ config('app.name') }}</title>
<style>
@page { margin:28pt 30pt 42pt; }
body { font-family:"DejaVu Sans",sans-serif; font-size:9pt; color:#263345; margin:0; }
.page + .page { page-break-before:always; }
.header { border-bottom:1pt solid #b99a62; padding-bottom:12pt; margin-bottom:14pt; }
.brand { font-family:"DejaVu Serif",serif; font-size:20pt; color:#263345; margin:0 0 4pt; }
.eyebrow { color:#997640; font-size:8pt; letter-spacing:2pt; margin-bottom:6pt; }
.meta { color:#77808b; font-size:7pt; margin-top:5pt; }
.grid { width:100%; border-collapse:separate; border-spacing:0; table-layout:fixed; }
.slot { width:50%; padding:0 5pt 10pt; vertical-align:top; }
.card { border:.7pt solid #e2d8c6; border-radius:9pt; padding:9pt; height:148pt; background:#fff; page-break-inside:avoid; }
.photo { height:72pt; text-align:center; margin-bottom:7pt; background:#faf9f6; }
.photo img { max-width:210pt; max-height:72pt; }
.missing { padding-top:35pt; color:#a0a5ad; font-size:8pt; }
.name { height:27pt; font-size:8.5pt; font-weight:bold; line-height:1.35; overflow:hidden; }
.detail { font-size:7pt; color:#74808d; line-height:1.4; }
.price { color:#96743d; font-size:11pt; font-weight:bold; margin-top:5pt; }
.note { color:#8b929a; font-size:6.5pt; text-align:center; margin-top:3pt; }
.empty { padding:40pt; text-align:center; background:#faf9f6; border:1pt solid #e2d8c6; }
a { color:#96743d; text-decoration:none; }
.section-heading { margin:0 5pt 12pt; border-left:3pt solid #b99a62; padding-left:10pt; }
.section-title { font-family:"DejaVu Serif",serif; font-size:16pt; margin:0 0 3pt; }
.section-material { font-size:8pt; color:#96743d; }
.index-title { font-family:"DejaVu Serif",serif; font-size:23pt; margin:20pt 0 8pt; }
.index-intro { color:#77808b; font-size:9pt; line-height:1.5; margin-bottom:20pt; }
.index-table { width:100%; border-collapse:collapse; }
.index-table th { background:#263345; color:#fff; text-align:left; font-size:8pt; padding:9pt; }
.index-table td { border-bottom:.5pt solid #e8e1d6; font-size:9pt; padding:8pt 9pt; }
.index-table tr { page-break-inside:avoid; }
.index-table .number { text-align:right; white-space:nowrap; }
</style></head><body>
@foreach($indexPages as $indexPage)
<section class="page">
    <div class="header"><div class="eyebrow">CATÁLOGO DE PIEZAS</div><div class="brand">{{ config('app.name') }}</div><div class="meta">{{ $items->count() }} piezas disponibles · {{ $generatedAt->format('d/m/Y') }}</div></div>
    <div class="index-title">{{ $loop->first ? 'Índice del catálogo' : 'Índice · continuación' }}</div>
    <div class="index-intro">Explora el catálogo por categoría y después por material. Cada sección comienza en una nueva hoja.</div>
    @if($indexPage->isEmpty())<div class="empty">Por el momento no hay piezas disponibles en nuestro catálogo.</div>
    @else
    <table class="index-table"><thead><tr><th>Categoría</th><th>Material</th><th class="number">Piezas</th><th class="number">Página</th></tr></thead><tbody>
        @foreach($indexPage as $section)<tr><td>{{ $section['categoria'] }}</td><td>{{ $section['material'] }}</td><td class="number">{{ $section['items']->count() }}</td><td class="number">{{ $section['start_page'] }}</td></tr>@endforeach
    </tbody></table>
    @endif
</section>
@endforeach
@foreach($sections as $section)
@foreach($section['pages'] as $page)
<section class="page">
    <div class="header"><div class="eyebrow">CATÁLOGO DE PIEZAS</div><div class="brand">{{ config('app.name') }}</div><div class="meta">{{ $items->count() }} piezas disponibles · {{ $generatedAt->format('d/m/Y') }}@if($showPrices) · Precios en pesos mexicanos @endif</div></div>
    <div class="section-heading"><div class="section-title">{{ $section['categoria'] }}</div><div class="section-material">Material: {{ $section['material'] }} · {{ $section['items']->count() }} piezas @if(!$loop->first) · Continuación @endif</div></div>
    <table class="grid"><tbody>
        @foreach($page->values()->chunk(2) as $row)<tr>
            @foreach($row as $item)<td class="slot"><div class="card">
                <div class="photo">@if($item['imagen'])<img src="{{ $item['imagen'] }}" alt="">@else<div class="missing">Imagen no disponible</div>@endif</div>
                <div class="name">{{ $item['nombre'] }}</div>
                <div class="detail">Código: {{ $item['codigo'] }}</div>
                <div class="detail">{{ $item['categoria'] }}@if($item['categoria'] && $item['material']) · @endif{{ $item['material'] }}</div>
                @if($showPrices)<div class="price">{{ $item['precio'] }}</div>@endif
            </div></td>@endforeach
            @if($row->count()===1)<td class="slot"></td>@endif
        </tr>@endforeach
    </tbody></table>
    <div class="note">{{ $showPrices ? 'Disponibilidad y precios sujetos a confirmación.' : 'Disponibilidad sujeta a confirmación.' }} <a href="{{ $catalogUrl }}">Ver catálogo actualizado</a></div>
</section>
@endforeach
@endforeach
</body></html>

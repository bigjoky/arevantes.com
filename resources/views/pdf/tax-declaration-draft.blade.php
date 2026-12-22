@php
    use App\Services\Tax\Filing\DeclarationDraftPdf;
    $kinds = ['original' => 'Original', 'complementary' => 'Complementaria', 'substitute' => 'Sustitutiva'];
    $statuses = ['draft' => 'Borrador', 'confirmed' => 'Confirmada'];
    $models = ['303' => 'Modelo 303 · IVA. Autoliquidación', '390' => 'Modelo 390 · IVA. Declaración-resumen anual', '347' => 'Modelo 347 · Declaración anual de operaciones con terceras personas'];
    $pageRows = collect($rows)->groupBy('page');
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 22mm 14mm 18mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5pt; color: #1f2933; }
        .watermark { position: fixed; top: 38%; left: -8%; width: 120%; text-align: center; transform: rotate(-32deg);
            font-size: 40pt; font-weight: bold; color: #fbe4e4; letter-spacing: 2pt; z-index: -1000; }
        .banner { border: 1.5pt solid #b91c1c; color: #b91c1c; padding: 6pt 8pt; font-weight: bold; margin-bottom: 10pt; }
        h1 { font-size: 13pt; margin: 0 0 4pt; }
        h2 { font-size: 10pt; margin: 14pt 0 5pt; border-bottom: 0.6pt solid #9aa5b1; padding-bottom: 2pt; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border-bottom: 0.4pt solid #d9e2ec; padding: 2.5pt 3pt; text-align: left; vertical-align: top; }
        th { background: #f0f4f8; font-size: 7.5pt; }
        td.num { text-align: right; white-space: nowrap; font-family: 'DejaVu Sans Mono', monospace; }
        .meta td { border: none; padding: 1pt 3pt; }
        .meta td:first-child { color: #52606d; width: 32%; }
        .small { font-size: 7pt; color: #52606d; }
        .warn { color: #b91c1c; }
        .ok { color: #1f7a3a; }
        footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 6.5pt; color: #7b8794; }
    </style>
</head>
<body>
<div class="watermark">BORRADOR — NO VÁLIDO PARA PRESENTACIÓN</div>
<footer>
    Documento de revisión de Arevantes. No es el impreso de la AEAT ni sustituye a la «Vista previa» del formulario oficial.
    Generado el {{ $generatedAt->format('d/m/Y H:i') }} por {{ $generatedBy }}.
</footer>

<div class="banner">BORRADOR — NO VÁLIDO PARA PRESENTACIÓN. La presentación se realiza en la Sede electrónica de la AEAT importando el fichero y firmando allí.</div>
<h1>{{ $models[$draft->model] ?? 'Modelo '.$draft->model }}</h1>
<table class="meta">
    <tr><td>Ejercicio y periodo</td><td>{{ $draft->fiscal_year }} · {{ $draft->period }}</td></tr>
    <tr><td>Tipo de presentación</td><td>{{ $kinds[$draft->filing_kind] ?? $draft->filing_kind }}@if ($draft->corrected_receipt_number) · corrige el justificante {{ $draft->corrected_receipt_number }}@endif</td></tr>
    <tr><td>Versión del borrador</td><td>v{{ $draft->version }} · {{ $statuses[$draft->status] ?? $draft->status }} · {{ $draft->author_name }} · {{ $draft->created_at->format('d/m/Y H:i') }}</td></tr>
    <tr><td>Fichero</td><td>{{ $export ? $export->file_name.' (generado el '.$export->created_at->format('d/m/Y H:i').')' : 'Fichero que produciría esta versión (aún no generado)' }}</td></tr>
    <tr><td>SHA-256 del fichero</td><td class="small">{{ $fileSha256 }}</td></tr>
    <tr><td>Diseño de registro</td><td class="small">{{ $layout['version'] }} · SHA-256 {{ $layout['sha256'] }}</td></tr>
</table>

<h2>Comprobaciones</h2>
@if ($checks === [])
    <p class="ok">Se cumplen todas las comprobaciones.</p>
@else
    <ul>
        @foreach ($checks as $check)
            <li class="warn">{{ $check['label'] }}@if ($check['detail']) ({{ $check['detail'] }})@endif</li>
        @endforeach
    </ul>
@endif
@if ($fileErrors !== [] || $differences !== [])
    <p class="warn">
        El fichero no coincide con la versión guardada o no sigue el diseño:
        {{ implode(', ', [...$fileErrors, ...$differences]) }}
    </p>
@else
    <p class="ok small">El contenido del fichero, leído con el diseño oficial, coincide con la versión guardada.</p>
@endif

@foreach ($pageRows as $page => $items)
    <h2>{{ $page }}</h2>
    <table>
        <thead><tr><th style="width:9%">Campo</th><th style="width:7%">Casilla</th><th>Descripción oficial</th><th style="width:16%">Valor</th><th style="width:13%">Origen</th></tr></thead>
        <tbody>
        @foreach ($items as $row)
            <tr>
                <td>{{ $row['n'] }}</td>
                <td>{{ $row['box'] ? '['.$row['box'].']' : '' }}</td>
                <td>{{ $row['description'] }}@if ($row['reason'])<br><span class="small">Motivo: {{ $row['reason'] }}</span>@endif</td>
                <td class="num">{{ $row['value'] }}</td>
                <td>{{ $row['origin'] }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endforeach

@if ($draft->model === '347')
    <h2>Declarados ({{ count($records) }})</h2>
    @if ($records === [])
        <p>Ningún declarado.</p>
    @else
        <table>
            <thead><tr><th>NIF</th><th>Nombre</th><th>Clave</th><th>Prov.</th><th>Importe anual</th><th>1T</th><th>2T</th><th>3T</th><th>4T</th><th>Metálico</th></tr></thead>
            <tbody>
            @foreach ($records as $record)
                @php
                    $signed = fn ($sign, $amount) => DeclarationDraftPdf::amount($amount === null ? null : (($sign === 'N' ? '-' : '').$amount));
                @endphp
                <tr>
                    <td>{{ $record[5] }}</td>
                    <td>{{ $record[7] }}</td>
                    <td>{{ $record[12] }}</td>
                    <td>{{ $record[9] }}</td>
                    <td class="num">{{ $signed($record[13] ?? null, $record[14] ?? null) }}</td>
                    <td class="num">{{ $signed($record[21] ?? null, $record[22] ?? null) }}</td>
                    <td class="num">{{ $signed($record[25] ?? null, $record[26] ?? null) }}</td>
                    <td class="num">{{ $signed($record[29] ?? null, $record[30] ?? null) }}</td>
                    <td class="num">{{ $signed($record[33] ?? null, $record[34] ?? null) }}</td>
                    <td class="num">{{ DeclarationDraftPdf::amount($record[17] ?? null) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
@endif

<h2>Antes de presentar</h2>
<ol>
    <li>Importar el fichero en el formulario oficial del modelo en la Sede electrónica de la AEAT.</li>
    <li>Pulsar «Vista previa» para obtener el borrador oficial en PDF y compararlo con este documento.</li>
    <li>Firmar y enviar en la Sede, y registrar después el justificante en Arevantes.</li>
</ol>
</body>
</html>

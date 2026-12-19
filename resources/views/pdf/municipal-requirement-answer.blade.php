@php
    $applicantName = $customer ? trim($customer->company_name ?: trim($customer->first_name.' '.$customer->last_name)) : null;
    $applicantTaxId = $customer?->tax_id ?: $customer?->document_number;
    $site = $installation->siteSnapshot();
    $representative = $procedure->value('filed_by_representative') === true;
    $dash = fn ($value) => filled($value) ? $value : '—';
    $days = $procedure->requirement_business_days;
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 22mm 20mm; }
        body { margin: 0; font-family: DejaVu Sans, sans-serif; color: #1c2922; font-size: 10pt; line-height: 1.5; }
        h1 { margin: 0 0 6mm; font-size: 13pt; text-align: center; text-transform: uppercase; letter-spacing: .3pt; }
        .to { margin-bottom: 6mm; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 5mm; }
        .data th { width: 34%; padding: 1.6mm 2mm; text-align: left; vertical-align: top; color: #526159; font-size: 8.5pt; font-weight: normal; border-bottom: 1px solid #e3e9e5; }
        .data td { padding: 1.6mm 2mm; vertical-align: top; border-bottom: 1px solid #e3e9e5; }
        h2 { margin: 5mm 0 2mm; font-size: 10.5pt; }
        .quote { margin: 2mm 0 3mm; padding: 2mm 3mm; border-left: 2px solid #cfd9d3; white-space: pre-line; }
        .pending { color: #9b2c1c; }
        .sign { margin-top: 14mm; }
        .sign td { width: 50%; padding-top: 20mm; vertical-align: top; font-size: 9pt; border-top: 0; }
        .line { border-top: 1px solid #1c2922; padding-top: 1.5mm; margin-right: 8mm; }
        .muted { color: #65736b; font-size: 8pt; }
    </style>
</head>
<body>
<h1>Escrito de contestación a requerimiento</h1>

<div class="to">
    A la atención de: <strong>{{ $definition['authority'] }}</strong><br>
    {{ $municipality['name'] }}
</div>

<table class="data">
    <tr><th>Procedimiento</th><td>{{ $definition['label'] }}</td></tr>
    <tr><th>Registro de entrada de la solicitud</th><td>{{ $dash($procedure->registry_number) }}{{ $procedure->submitted_on ? ' · '.$procedure->submitted_on->format('d/m/Y') : '' }}</td></tr>
    <tr><th>Interesado</th><td>{{ $dash($applicantName) }} · {{ $dash($applicantTaxId) }}</td></tr>
    @if ($representative)
        <tr><th>Representante</th><td>{{ $dash($company['legal_name'] ?? null) }} · {{ $dash($company['tax_id'] ?? null) }}</td></tr>
    @endif
    <tr><th>Emplazamiento</th><td>{{ $dash($site['address']) }}</td></tr>
    <tr><th>Referencia catastral</th><td>{{ $dash($installation->cadastral_reference) }}</td></tr>
</table>

<h2>EXPONE</h2>
<p>
    Que con fecha {{ $procedure->requirement_notified_on?->format('d/m/Y') ?? '____________' }} se ha notificado requerimiento en el procedimiento indicado{{ $days ? ', con un plazo de '.$days.' días hábiles para atenderlo' : '' }}, con el siguiente contenido:
</p>
<div class="quote">{{ $dash($summary['content']) }}</div>
<p>Que, dentro del plazo concedido, se aporta la documentación siguiente:</p>
@if ($summary['documents'] === [])
    <p class="pending">— Todavía no se ha adjuntado al trámite ningún documento posterior al requerimiento. —</p>
@else
    <ol>
        @foreach ($summary['documents'] as $document)
            <li>{{ $document['kind'] }}: {{ $document['name'] }}</li>
        @endforeach
    </ol>
@endif

<h2>SOLICITA</h2>
<p>Que se tenga por contestado el requerimiento, se una al expediente la documentación aportada y se continúe la tramitación del procedimiento.</p>

<p class="sign">En ____________________, a ____ de ____________________ de ________</p>
<table class="sign" style="width: 100%;">
    <tr>
        <td><div class="line">Firma del interesado</div></td>
        @if ($representative)
            <td><div class="line">Firma del representante</div></td>
        @endif
    </tr>
</table>

<p class="muted">Se presenta junto con la documentación relacionada por el mismo canal que la solicitud (Sede Electrónica, Oficina de Atención Ciudadana o Registro General).</p>
</body>
</html>

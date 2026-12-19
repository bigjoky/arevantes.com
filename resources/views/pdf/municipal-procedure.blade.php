@php
    $fields = app(\App\Services\MunicipalProcedures\MunicipalProcedureFields::class);
    $definitions = $fields->definitions($procedure->type);
    $applicantName = $customer ? trim($customer->company_name ?: trim($customer->first_name.' '.$customer->last_name)) : null;
    $applicantTaxId = $customer?->tax_id ?: $customer?->document_number;
    $applicantAddress = $customer ? collect([$customer->address_line_1, $customer->address_line_2, $customer->postal_code, $customer->city, $customer->province_state])->filter()->join(', ') : null;
    $site = $installation->siteSnapshot();
    $statusLabels = ['ok' => 'Disponible', 'missing' => 'Falta', 'blocked' => 'Impide el trámite', 'warning' => 'Aviso', 'manual' => 'Aportar'];
    $dash = fn ($value) => filled($value) ? $value : '—';
    $technical = collect([
        'Potencia pico' => $installation->system_power_kw ? $installation->system_power_kw.' kWp' : null,
        'Número de módulos' => $installation->panel_count,
        'Inversor' => $installation->inverter_brand,
        'Almacenamiento' => $installation->battery_capacity_kwh ? $installation->battery_capacity_kwh.' kWh' : null,
        'Tensión de conexión' => $installation->electrical_voltage_v ? $installation->electrical_voltage_v.' V' : null,
        'Fases' => $installation->electrical_phase,
        'Potencia contratada' => $installation->contracted_power_kw ? $installation->contracted_power_kw.' kW' : null,
    ])->merge(collect([
        'CUPS' => $installation->cups,
        'Código de autoconsumo (CAU)' => $installation->cau,
        'Certificado de instalación eléctrica (CIE)' => collect([$installation->cie_number, $installation->cie_date?->format('d/m/Y')])->filter()->join(' · '),
        'Puesta en funcionamiento' => collect([$installation->commissioning_reference, $installation->commissioning_date?->format('d/m/Y')])->filter()->join(' · '),
    ])->filter());
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 26mm 15mm 20mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: DejaVu Sans, sans-serif; color: #1c2922; font-size: 9pt; line-height: 1.42; }
        header { position: fixed; top: -19mm; left: 0; right: 0; height: 15mm; border-bottom: 1.5px solid #1f6b45; }
        footer { position: fixed; bottom: -13mm; left: 0; right: 0; padding-top: 2.5mm; border-top: 1px solid #d9e1dc; color: #65736b; font-size: 7.5pt; }
        .logo { max-width: 40mm; max-height: 12mm; }
        .brand { color: #155a39; font-size: 16pt; font-weight: bold; }
        .header-reference { float: right; padding-top: 1.5mm; text-align: right; color: #526159; font-size: 8pt; }
        .header-reference strong { display: block; color: #183e2b; font-size: 9.5pt; }
        .page-number:after { content: counter(page); }
        .notice { margin-bottom: 4mm; padding: 3mm; border: 1px solid #d9a441; background: #fdf6e7; color: #6a4a0c; font-size: 8pt; }
        h1 { margin: 0 0 1mm; color: #123c28; font-size: 17pt; }
        h2 { margin: 5mm 0 2.5mm; padding-bottom: 1.5mm; border-bottom: 1px solid #cfd9d3; color: #183e2b; font-size: 11pt; }
        .subtitle { color: #43534a; font-size: 9.5pt; }
        table.data { width: 100%; border-collapse: collapse; }
        .data th { width: 38%; padding: 1.8mm 2mm; text-align: left; vertical-align: top; color: #526159; font-size: 8pt; font-weight: normal; border-bottom: 1px solid #e3e9e5; }
        .data td { padding: 1.8mm 2mm; vertical-align: top; font-weight: bold; border-bottom: 1px solid #e3e9e5; }
        .check td { padding: 1.6mm 2mm; border-bottom: 1px solid #e3e9e5; vertical-align: top; }
        .badge { display: inline-block; padding: .4mm 1.8mm; border-radius: 6px; font-size: 7pt; font-weight: bold; white-space: nowrap; }
        .ok { background: #e3f1e8; color: #1f6b45; } .missing { background: #fbe9e7; color: #9b2c1c; } .blocked { background: #9b2c1c; color: #fff; }
        .warning { background: #fdf0d5; color: #7a5410; } .manual { background: #e8edf3; color: #2d4a66; }
        .muted { color: #65736b; font-size: 8pt; }
        .page-break { page-break-before: always; }
        ul { margin: 0; padding-left: 5mm; } li { margin-bottom: 1mm; }
        .paragraph { white-space: pre-line; }
    </style>
</head>
<body>
<header>
    @if ($company['logo_data'] ?? null)
        <img class="logo" src="{{ $company['logo_data'] }}" alt="">
    @else
        <span class="brand">{{ $company['trade_name'] ?? $company['legal_name'] ?? 'Arevantes' }}</span>
    @endif
    <div class="header-reference">
        {{ $municipality['name'] }}
        <strong>{{ $definition['label'] }}</strong>
    </div>
</header>
<footer>
    Expediente preparatorio · {{ $installation->project_reference ?: 'Instalación '.$installation->id }} · Generado el {{ $generatedAt->format('d/m/Y H:i') }} · Página <span class="page-number"></span>
</footer>

<div class="notice">
    Documento preparatorio elaborado por {{ rtrim($company['legal_name'] ?? 'Arevantes', '.') }}. No sustituye al impreso oficial:
    la presentación se realiza con «{{ $definition['official_form'] }}» ante {{ $definition['authority'] }}.
    Los campos con «—» no constan en la ficha y deben completarse antes de presentar.
</div>

<h1>{{ $definition['label'] }}</h1>
<div class="subtitle">{{ $municipality['name'] }} · {{ $definition['authority'] }}</div>

<h2>Normativa y presentación</h2>
<table class="data">
    <tr><th>Impreso oficial</th><td>{{ $definition['official_form'] }}</td></tr>
    <tr><th>Base normativa</th><td>{{ $definition['legal_basis'] }}</td></tr>
    <tr><th>Forma de presentación</th><td>{{ $definition['submission'] }}</td></tr>
    <tr><th>Momento</th><td>{{ $definition['timing'] }}</td></tr>
    @if ($procedure->registry_number)
        <tr><th>Registro de entrada</th><td>{{ $procedure->registry_number }} · {{ $procedure->submitted_on?->format('d/m/Y') }}</td></tr>
    @endif
</table>

<h2>Interesado y representante</h2>
<table class="data">
    <tr><th>{{ $procedure->type === 'icio_bonus' ? 'Dueño de la obra' : ($procedure->type === 'ibi_bonus' ? 'Interesado / obligado tributario' : 'Declarante') }}</th><td>{{ $dash($applicantName) }}</td></tr>
    <tr><th>DNI / NIF / NIE</th><td>{{ $dash($applicantTaxId) }}</td></tr>
    <tr><th>Domicilio</th><td>{{ $dash($applicantAddress) }}</td></tr>
    <tr><th>Teléfono · correo</th><td>{{ $dash(collect([$customer?->phone, $customer?->email])->filter()->join(' · ')) }}</td></tr>
    @if ($procedure->value('filed_by_representative') === false)
    <tr><th>Representante</th><td>No procede: presenta el titular</td></tr>
    @else
    <tr><th>Representante</th><td>{{ $dash($company['legal_name'] ?? null) }}</td></tr>
    <tr><th>NIF del representante</th><td>{{ $dash($company['tax_id'] ?? null) }}</td></tr>
    <tr><th>Domicilio del representante</th><td>{{ $dash(collect([$company['address'] ?? null, $company['postal_code'] ?? null, $company['city'] ?? null, $company['province'] ?? null])->filter()->join(', ')) }}</td></tr>
    @endif
</table>

<h2>Emplazamiento</h2>
<table class="data">
    <tr><th>Dirección</th><td>{{ $dash($site['address']) }}</td></tr>
    <tr><th>Referencia catastral</th><td>{{ $dash($installation->cadastral_reference) }}</td></tr>
    @if ($ibiYears)
        <tr><th>Ejercicios bonificables</th><td>{{ $ibiYears['years'] ? implode(', ', $ibiYears['years']) : 'Ninguno: fuera de plazo' }}</td></tr>
    @endif
</table>

<h2>Datos del trámite</h2>
<table class="data">
    @foreach ($definitions as $key => $field)
        @continue(in_array($key, ['cau', 'cups'], true) && ! $procedure->value('shared_horizontal_property'))
        <tr>
            <th>{{ \App\Services\MunicipalProcedures\MunicipalProcedureFields::LABELS[$key] ?? $key }}</th>
            <td class="{{ $field['type'] === 'text' ? 'paragraph' : '' }}">{{ $fields->display($key, $procedure->value($key)) }}</td>
        </tr>
    @endforeach
</table>

@if ($savings)
    @php($money = fn ($value) => number_format((float) $value, 2, ',', '.').' €')
    <h2>Ahorro estimado de la bonificación</h2>
    @if ($savings['status'] === 'estimated' && $savings['type'] === 'icio')
        <table class="data">
            <tr><th>Base estimada (presupuesto sin IVA)</th><td>{{ $money($savings['base']) }}</td></tr>
            <tr><th>Cuota del ICIO ({{ number_format($savings['tax_rate'], 1, ',', '.') }} %)</th><td>{{ $money($savings['quota']) }}</td></tr>
            <tr><th>Bonificación ({{ $savings['bonus_percent'] }} %)</th><td>{{ $money($savings['saving']) }}</td></tr>
            <tr><th>Cuota a pagar con la bonificación</th><td>{{ $money($savings['payable']) }}</td></tr>
        </table>
    @elseif ($savings['status'] === 'estimated')
        <table class="data">
            <tr><th>Cuota íntegra anual del IBI</th><td>{{ $money($savings['annual_quota']) }}</td></tr>
            <tr><th>Bonificación anual ({{ $savings['bonus_percent'] }} %{{ $savings['capped'] ? ', limitada al '.$savings['cap_percent'].' % del coste' : '' }})</th><td>{{ $money($savings['annual_saving']) }}</td></tr>
            @foreach ($savings['years'] as $year)
                <tr><th>Ejercicio {{ $year['year'] }}</th><td>{{ $money($year['saving']) }}</td></tr>
            @endforeach
            <tr><th>Ahorro total estimado</th><td>{{ $money($savings['saving']) }}</td></tr>
        </table>
    @elseif ($savings['status'] === 'missing')
        <p class="muted">Sin estimación: falta {{ implode(', ', $savings['missing']) }}.</p>
    @else
        <p class="muted">La bonificación no procede tal como está el trámite: {{ implode('; ', $savings['reasons']) }}.</p>
    @endif
    @foreach ($savings['notes'] ?? [] as $note)
        <p class="muted">{{ $note }}</p>
    @endforeach
    <p class="muted">Estimación según {{ $savings['source'] }}. El importe definitivo lo fija el Ayuntamiento al liquidar y resolver.</p>
@endif

@if ($withReport)
    <div class="page-break"></div>
    <h1>Memoria técnica descriptiva</h1>
    <div class="subtitle">Instalación de autoconsumo con energía solar fotovoltaica · {{ $dash($site['address']) }}</div>

    <h2>1. Objeto</h2>
    <p>
        Descripción de la instalación de autoconsumo fotovoltaico en el inmueble con referencia catastral
        {{ $dash($installation->cadastral_reference) }}, a efectos de {{ mb_strtolower($definition['label']) }}
        ante el {{ $municipality['name'] }}.
    </p>
    @if ($procedure->value('works_description'))
        <p class="paragraph">{{ $procedure->value('works_description') }}</p>
    @endif

    <h2>2. Características técnicas</h2>
    <table class="data">
        @foreach ($technical as $label => $value)
            <tr><th>{{ $label }}</th><td>{{ $dash($value) }}</td></tr>
        @endforeach
    </table>

    @if ($equipment->isNotEmpty())
        <h2>3. Equipos registrados en la instalación</h2>
        <table class="data">
            @foreach ($equipment as $name => $count)
                <tr><th>{{ $name }}</th><td>{{ $count }} ud.</td></tr>
            @endforeach
        </table>
    @else
        <h2>3. Equipos</h2>
        <p class="muted">La ficha de la instalación todavía no tiene equipos registrados.</p>
    @endif

    @if ($installation->technical_notes)
        <h2>4. Observaciones técnicas</h2>
        <p class="paragraph">{{ $installation->technical_notes }}</p>
    @endif
@endif

<div class="page-break"></div>
<h1>Comprobación y documentación</h1>
<div class="subtitle">Estado a {{ $generatedAt->format('d/m/Y') }} según los datos de la app</div>
<table class="data check">
    @foreach ($checklist as $item)
        <tr>
            <td style="width: 24mm"><span class="badge {{ $item['status'] }}">{{ $statusLabels[$item['status']] }}</span></td>
            <td>
                <strong>{{ $item['label'] }}</strong>
                @if ($item['detail'])<div class="muted">{{ $item['detail'] }}</div>@endif
            </td>
        </tr>
    @endforeach
</table>

<h2>Documentación que exige el trámite</h2>
<ul>
    @foreach ($definition['documents'] as $document)
        <li>{{ $document }}</li>
    @endforeach
</ul>
<p class="muted">Impreso y ficha oficial: {{ $definition['form_url'] }}</p>
</body>
</html>

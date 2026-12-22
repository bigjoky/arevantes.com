<?php

namespace App\Services\Tax\Filing;

use App\Models\TaxDeclarationDraft;
use App\Models\TaxDeclarationExport;
use App\Models\User;
use Brick\Math\BigDecimal;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Review copy of a declaration before it is filed: "BORRADOR — NO VÁLIDO PARA PRESENTACIÓN". It is built by reading the
 * AEAT file itself back with the official layout (an exported file byte for byte, or the file a draft version would
 * produce), so it shows exactly what the AEAT form will import. It is an Arevantes review document, not the AEAT form.
 */
final class DeclarationDraftPdf
{
    /** Spanish wording of each check code, as the drafts screen shows it. */
    public const CHECKS = [
        'layout_not_available' => 'No hay diseño de registro oficial para este modelo y ejercicio',
        'period_not_supported' => 'Este periodo no está soportado',
        'company_identity_incomplete' => 'Falta el NIF o la razón social de la empresa',
        'census_not_supported' => 'Los datos censales del periodo no están registrados o no están soportados',
        'model_390_obligation_unknown' => 'No está registrado si la empresa debe presentar el modelo 390',
        'model_390_not_obliged_or_unknown' => 'La obligación del modelo 390 no está registrada o no procede',
        'model_347_not_obliged_or_unknown' => 'La obligación del modelo 347 no está registrada o no procede',
        'erp_period_not_supported' => 'El cálculo del ERP aún no cubre este periodo',
        'previous_period_not_recorded' => 'No está registrada la presentación del periodo anterior',
        'instructions_not_published' => 'La AEAT aún no ha publicado las instrucciones de este ejercicio',
        'year_not_finished' => 'El ejercicio no ha terminado',
        'books_do_not_match_accounting' => 'Los libros de IVA no cuadran con la contabilidad (cuentas 472 y 477)',
        'documents_pending_review' => 'Hay documentos pendientes de revisión fiscal',
        'province_unknown' => 'Se desconoce la provincia de un declarado',
        'erp_changed_since_saved' => 'Los datos del ERP han cambiado después de guardar esta versión',
        'required_field_missing' => 'Campo obligatorio sin valor',
        'zero_rate_not_classified' => 'Hay documentos al 0 % sin clasificar en las casillas 59, 60, 120, 122, 150 o 152',
        'formula_mismatch' => 'La casilla de resultado no sigue la fórmula oficial',
        'declaration_type_not_allowed' => 'El tipo de declaración no corresponde al resultado',
        'spanish_iban_required' => 'La domiciliación o la devolución requieren un IBAN español',
        'period_not_finished' => 'El periodo no ha terminado',
        'original_already_filed' => 'Ya hay una presentación original registrada para este periodo',
        'corrected_filing_not_current' => 'El justificante corregido no es la presentación vigente',
        'layout_error' => 'Un valor no cabe en el diseño de registro oficial',
    ];

    public const ORIGINS = ['erp' => 'ERP', 'company' => 'Datos de empresa', 'census' => 'Censo', 'previous_filing' => 'Presentación anterior',
        'derived' => 'Fórmula', 'manual' => 'Introducido'];

    public function __construct(private readonly DeclarationFile $files, private readonly DeclarationDraftService $service) {}

    /** @return array{bytes: string, name: string} */
    public function render(TaxDeclarationDraft $draft, ?TaxDeclarationExport $export, User $user): array
    {
        $document = $this->html($draft, $export, $user);
        $options = new Options;
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);
        $pdf = new Dompdf($options);
        $pdf->loadHtml($document['html']);
        $pdf->setPaper('A4');
        $pdf->render();

        return ['bytes' => $pdf->output(), 'name' => $document['name']];
    }

    /** @return array{html: string, name: string} */
    public function html(TaxDeclarationDraft $draft, ?TaxDeclarationExport $export, User $user): array
    {
        $layout = AeatLayout::for($draft->model, (int) $draft->fiscal_year);
        abort_unless($layout !== null, 404);
        $file = $export ? ['bytes' => $export->contents(), 'name' => $export->file_name, 'errors' => []] : $this->files->build($draft);
        $reader = new AeatRecordReader;
        $read = $reader->read($draft->model, $layout, $file['bytes']);
        $content = $draft->content ?? [];
        $differences = AeatRecordReader::differences($layout, $content['fields'] ?? [], $read['fields']);

        $html = view('pdf.tax-declaration-draft', [
            'draft' => $draft,
            'export' => $export,
            'layout' => $layout,
            'rows' => $this->rows($layout, $read, $content),
            'records' => $read['records'],
            'checks' => array_map(fn ($check) => ['label' => self::CHECKS[$check['code']] ?? $check['code'],
                'detail' => collect($check)->except('code')->map(fn ($value, $key) => $key.': '.(is_array($value) ? implode(', ', $value) : $value))->implode('; ')],
                $this->service->checks($draft)),
            'fileSha256' => hash('sha256', $file['bytes']),
            'fileErrors' => [...$file['errors'], ...$reader->errors],
            'differences' => $differences,
            'generatedBy' => $user->name,
            'generatedAt' => now(),
        ])->render();
        $name = $file['name'] ?: "{$draft->model}_{$draft->fiscal_year}_{$draft->period}_v{$draft->version}";

        return ['html' => $html, 'name' => 'BORRADOR_'.preg_replace('/\.txt$/', '', $name).'.pdf'];
    }

    /** Fields the file holds with a value, plus the required ones; amounts in Spanish notation. */
    private function rows(array $layout, array $read, array $content): array
    {
        $rows = [];
        foreach ($read['pages'] as $page) {
            foreach ($layout['pages'][$page] as $field) {
                $key = "{$page}#{$field['n']}";
                if (! in_array($field['kind'], ['field', 'box', 'zero'], true) || ! array_key_exists($key, $read['fields'])) {
                    continue;
                }
                $value = $read['fields'][$key];
                $numeric = in_array($field['type'], ['Num', 'N'], true);
                $empty = $value === null || ($numeric && BigDecimal::of($value)->isZero());
                $required = in_array($key, $content['required'] ?? [], true);
                if ($empty && ! $required) {
                    continue;
                }
                $saved = $content['fields'][$key] ?? [];
                $rows[] = ['page' => $page, 'n' => $field['n'], 'box' => $field['box'] ?? null, 'description' => $field['desc'],
                    'value' => $value === null ? '—' : ($numeric && ($field['scale'] ?? 0) > 0 ? self::amount($value) : $value),
                    'origin' => self::ORIGINS[$saved['origin'] ?? ''] ?? '', 'reason' => $saved['reason'] ?? null];
            }
        }

        return $rows;
    }

    public static function amount(?string $value): string
    {
        if ($value === null) {
            return '—';
        }
        $number = BigDecimal::of($value)->toScale(2);
        [$integer, $decimals] = explode('.', (string) $number->abs());

        return ($number->isNegative() ? '-' : '').number_format((int) $integer, 0, ',', '.').','.$decimals;
    }
}

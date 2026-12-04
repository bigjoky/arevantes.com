<?php

namespace App\Services\Tax\Filing;

use App\Services\Tax\Model347Design;

/**
 * Record layout of the 347 file (AEAT, "Modelo 347 – Ejercicio 2025 y siguientes", SHA-256 in Model347Design): one
 * declarant record (type 1) and one declared-party record (type 2) per party, 500 positions each, ISO-8859-1.
 * Positions are transcribed from the PDF; signed amounts are a sign position ("N" when negative) plus 15 digits.
 * Property records (type 2, "registro de inmueble") are not written: leases are not modelled.
 */
final class Model347Layout
{
    public const RECORD_LENGTH = 500;

    public static function layout(int $year): array
    {
        $field = fn (int $n, int $from, int $to, string $type, string $desc, array $extra = []) => ['n' => $n, 'pos' => $from,
            'len' => $to - $from + 1, 'type' => $type, 'desc' => $desc, 'kind' => 'field', ...$extra];
        $constant = fn (int $n, int $from, int $to, string $type, string $value, string $desc) => $field($n, $from, $to, $type, $desc,
            ['kind' => 'constant', 'value' => $value]);
        $blank = fn (int $n, int $from, int $to) => $field($n, $from, $to, 'An', 'Blancos', ['kind' => 'reserved']);
        $nif = ['align' => 'right_zero'];
        $amount = ['scale' => 2];

        return ['model' => '347', 'year' => $year, 'version' => '347-2025-siguientes', 'source' => Model347Design::SOURCE,
            'sha256' => Model347Design::SOURCE_SHA256, 'header' => null, 'writable' => ['R1'], 'required' => ['R1'],
            'pages' => [
                'R1' => [
                    $constant(1, 1, 1, 'Num', '1', 'Tipo de registro'), $constant(2, 2, 4, 'Num', '347', 'Modelo declaración'),
                    $field(3, 5, 8, 'Num', 'Ejercicio'), $field(4, 9, 17, 'An', 'NIF del declarante', $nif),
                    $field(5, 18, 57, 'An', 'Apellidos y nombre, razón social o denominación del declarante'),
                    $constant(6, 58, 58, 'A', 'T', 'Tipo de soporte: transmisión telemática'),
                    $field(7, 59, 67, 'Num', 'Persona con quién relacionarse: teléfono'),
                    $field(8, 68, 107, 'An', 'Persona con quién relacionarse: apellidos y nombre'),
                    $field(9, 108, 120, 'Num', 'Número identificativo de la declaración (empieza por 347)'),
                    $field(10, 121, 121, 'A', 'Declaración complementaria (C)'), $field(11, 122, 122, 'A', 'Declaración sustitutiva (S)'),
                    $field(12, 123, 135, 'Num', 'Número identificativo de la declaración anterior'),
                    $field(13, 136, 144, 'Num', 'Número total de personas y entidades'),
                    $field(14, 145, 145, 'A', 'Signo del importe total anual'), $field(15, 146, 160, 'Num', 'Importe total anual de las operaciones', $amount),
                    $field(16, 161, 169, 'Num', 'Número total de inmuebles'),
                    $field(17, 170, 170, 'A', 'Signo del importe total de arrendamientos'),
                    $field(18, 171, 185, 'Num', 'Importe total de las operaciones de arrendamiento de locales de negocio', $amount),
                    $blank(19, 186, 390), $field(20, 391, 399, 'An', 'NIF del representante legal', $nif), $blank(21, 400, 487),
                    $field(22, 488, 500, 'An', 'Sello electrónico reservado para la AEAT', ['kind' => 'reserved']),
                ],
                'R2' => [
                    $constant(1, 1, 1, 'Num', '2', 'Tipo de registro'), $constant(2, 2, 4, 'Num', '347', 'Modelo declaración'),
                    $field(3, 5, 8, 'Num', 'Ejercicio'), $field(4, 9, 17, 'An', 'NIF del declarante', $nif),
                    $field(5, 18, 26, 'An', 'NIF del declarado', $nif), $field(6, 27, 35, 'An', 'NIF del representante legal', $nif),
                    $field(7, 36, 75, 'An', 'Apellidos y nombre, razón social o denominación del declarado'),
                    $constant(8, 76, 76, 'A', 'D', 'Tipo de hoja'), $field(9, 77, 78, 'Num', 'Código provincia'),
                    $field(10, 79, 80, 'An', 'Código país'), $blank(11, 81, 81), $field(12, 82, 82, 'A', 'Clave operación'),
                    $field(13, 83, 83, 'A', 'Signo importe anual'), $field(14, 84, 98, 'Num', 'Importe anual de las operaciones', $amount),
                    $field(15, 99, 99, 'A', 'Operación seguro'), $field(16, 100, 100, 'A', 'Arrendamiento local negocio'),
                    $field(17, 101, 115, 'Num', 'Importe percibido en metálico', $amount),
                    $field(18, 116, 116, 'A', 'Signo transmisiones de inmuebles'),
                    $field(19, 117, 131, 'Num', 'Importe anual percibido por transmisiones de inmuebles sujetas a IVA', $amount),
                    $field(20, 132, 135, 'Num', 'Ejercicio del cobro en metálico'),
                    $field(21, 136, 136, 'A', 'Signo primer trimestre'), $field(22, 137, 151, 'Num', 'Importe primer trimestre', $amount),
                    $field(23, 152, 152, 'A', 'Signo inmuebles primer trimestre'), $field(24, 153, 167, 'Num', 'Inmuebles primer trimestre', $amount),
                    $field(25, 168, 168, 'A', 'Signo segundo trimestre'), $field(26, 169, 183, 'Num', 'Importe segundo trimestre', $amount),
                    $field(27, 184, 184, 'A', 'Signo inmuebles segundo trimestre'), $field(28, 185, 199, 'Num', 'Inmuebles segundo trimestre', $amount),
                    $field(29, 200, 200, 'A', 'Signo tercer trimestre'), $field(30, 201, 215, 'Num', 'Importe tercer trimestre', $amount),
                    $field(31, 216, 216, 'A', 'Signo inmuebles tercer trimestre'), $field(32, 217, 231, 'Num', 'Inmuebles tercer trimestre', $amount),
                    $field(33, 232, 232, 'A', 'Signo cuarto trimestre'), $field(34, 233, 247, 'Num', 'Importe cuarto trimestre', $amount),
                    $field(35, 248, 248, 'A', 'Signo inmuebles cuarto trimestre'), $field(36, 249, 263, 'Num', 'Inmuebles cuarto trimestre', $amount),
                    $field(37, 264, 280, 'An', 'NIF operador comunitario'), $field(38, 281, 281, 'A', 'Operaciones régimen especial criterio de caja'),
                    $field(39, 282, 282, 'A', 'Operación con inversión del sujeto pasivo'),
                    $field(40, 283, 283, 'A', 'Operación con bienes vinculados al régimen de depósito distinto del aduanero'),
                    $field(41, 284, 284, 'A', 'Signo criterio de caja'), $field(42, 285, 299, 'Num', 'Importe anual devengado conforme al criterio de caja', $amount),
                    $field(43, 300, 305, 'Num', 'Número de convocatoria BDNS'), $blank(44, 306, 500),
                ],
            ]];
    }
}

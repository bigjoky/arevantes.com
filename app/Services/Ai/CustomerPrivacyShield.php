<?php

namespace App\Services\Ai;

use App\Models\Person;
use Illuminate\Support\Facades\DB;

/**
 * Impide que nombre, correo, teléfono y NIF de clientes salgan hacia un proveedor externo de IA.
 * Cada cliente viaja como un código (CLIENTE-12) y su nombre se repone en la respuesta, ya en el servidor.
 *
 * Con estado: una instancia por petición a la IA (véase fresh()).
 */
class CustomerPrivacyShield
{
    /** @var array<string, string> código => texto que se repone en la respuesta */
    private array $names = [];

    /** @var array<int, Person> clientes incluidos en el contexto autorizado */
    private array $known = [];

    public static function active(): bool
    {
        return ! (config('ai.default') === 'ollama' && config('ai.include_personal_data'));
    }

    public function fresh(): self
    {
        $this->names = [];
        $this->known = [];

        return $this;
    }

    /** Identifica a un cliente dentro del contexto: su nombre, o su código si el filtro está activo. */
    public function label(?Person $customer, string $fallback = 'unassigned'): string
    {
        $name = $customer ? (trim((string) $customer->company_name) ?: trim($customer->first_name.' '.$customer->last_name)) : '';
        if ($name === '') {
            return $fallback;
        }
        if (! self::active()) {
            return $name;
        }
        $this->names[$this->code($customer->id)] = $name;
        $this->known[$customer->id] = $customer;

        return $this->code($customer->id);
    }

    /** Filtro final sobre todo el texto que se va a enviar, incluido lo que haya escrito el usuario. */
    public function protect(string $text): string
    {
        if (! self::active()) {
            return $text;
        }
        // Un código escrito a mano no debe servir para averiguar el nombre de ese cliente.
        $issued = $this->names;
        $text = preg_replace_callback('/\bCLIENTE-\d+\b/u', fn (array $match) => isset($issued[$match[0]]) ? $match[0] : 'CLIENTE', $text);
        $text = preg_replace('/[\p{L}\p{N}._%+-]+@[\p{L}\p{N}.-]+\.\p{L}{2,}/u', '[correo]', $text);

        $folded = $this->fold($text);
        $phones = [];
        $taxIds = [];
        $customers = DB::table('people')->where('category', 'customer')->orderBy('id')
            ->get(['id', 'first_name', 'last_name', 'company_name', 'phone', 'tax_id', 'document_number', 'billing_tax_id']);
        foreach ($customers as $customer) {
            if (strlen($phone = $this->phone((string) $customer->phone)) >= 9) {
                $phones[$phone] = true;
            }
            foreach ([$customer->tax_id, $customer->document_number, $customer->billing_tax_id] as $taxId) {
                if (strlen($taxId = $this->taxId((string) $taxId)) >= 8) {
                    $taxIds[$taxId] = true;
                }
            }
            foreach ($this->fullNames($customer) as $name) {
                if (str_contains($folded, $this->fold($name))) {
                    $text = $this->replaceName($text, $name, (int) $customer->id);
                }
            }
        }
        // De los clientes que ya están en el contexto se ocultan también nombre o apellidos sueltos.
        foreach ($this->known as $id => $customer) {
            foreach (preg_split('/\s+/u', trim($customer->first_name.' '.$customer->last_name)) as $part) {
                if (mb_strlen($part) >= 3) {
                    $text = $this->replaceName($text, $part, $id);
                }
            }
        }
        $text = $this->mask($text, '\+?\d(?:[ .()\/-]{0,2}\d){8,16}', $phones, $this->phone(...), '[teléfono]');

        return $this->mask($text, '(?:ES[ -]?)?(?:[A-Za-z][ .-]?)?\d(?:[ .-]?\d){6,7}(?:[ .-]?[A-Za-z0-9])?', $taxIds, $this->taxId(...), '[NIF]');
    }

    /**
     * Sustituye los números conocidos. Prueba cada inicio y cada final de palabra, para que una cifra
     * o letra suelta al lado («nº 1 612345678», «a 12345678Z») no impida reconocerlos.
     *
     * @param  array<int|string, true>  $known
     */
    private function mask(string $text, string $pattern, array $known, callable $normalize, string $mask): string
    {
        if ($known === [] || ! preg_match_all('/(?<![\p{L}\p{N}])(?=('.$pattern.'))/iu', $text, $matches, PREG_OFFSET_CAPTURE)) {
            return $text;
        }
        $result = '';
        $position = 0;
        foreach ($matches[1] as [$candidate, $offset]) {
            if ($offset < $position) {
                continue;
            }
            for ($length = strlen($candidate); $length >= 8; $length--) {
                if (preg_match('/^[\p{L}\p{N}]/u', substr($text, $offset + $length, 4)) !== 1 && isset($known[$normalize(substr($candidate, 0, $length))])) {
                    $result .= substr($text, $position, $offset - $position).$mask;
                    $position = $offset + $length;
                    break;
                }
            }
        }

        return $result.substr($text, $position);
    }

    /** Repone los nombres en la respuesta de la IA. */
    public function restore(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map($this->restore(...), $value);
        }

        return is_string($value)
            ? preg_replace_callback('/\bCLIENTE-\d+\b/u', fn (array $match) => $this->names[$match[0]] ?? $match[0], $value)
            : $value;
    }

    private function code(int $id): string
    {
        return 'CLIENTE-'.$id;
    }

    /** @return list<string> */
    private function fullNames(object $customer): array
    {
        $first = trim((string) $customer->first_name);
        $last = trim((string) $customer->last_name);
        $company = trim((string) $customer->company_name);

        return array_values(array_filter([
            mb_strlen($company) >= 4 ? $company : null,
            $first !== '' && $last !== '' ? "{$first} {$last}" : null,
            $first !== '' && $last !== '' ? "{$last} {$first}" : null,
            $first !== '' && $last !== '' ? "{$last}, {$first}" : null,
        ]));
    }

    private function replaceName(string $text, string $name, int $id): string
    {
        $pattern = '';
        foreach (mb_str_split(preg_replace('/\s+/u', ' ', $name)) as $character) {
            $pattern .= match ($this->fold($character)) {
                ' ' => '\s+', 'a' => '[aáàäâ]', 'e' => '[eéèëê]', 'i' => '[iíìïî]', 'o' => '[oóòöô]', 'u' => '[uúùüû]', 'n' => '[nñ]', 'c' => '[cç]',
                default => preg_quote($character, '/'),
            };
        }

        return preg_replace_callback('/(?<![\p{L}\p{N}])'.$pattern.'(?![\p{L}\p{N}])/iu', function (array $match) use ($id): string {
            $this->names[$this->code($id)] ??= $match[0];

            return $this->code($id);
        }, $text);
    }

    private function fold(string $value): string
    {
        return strtr(preg_replace('/\s+/u', ' ', mb_strtolower($value)), [
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e', 'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u', 'ñ' => 'n', 'ç' => 'c',
        ]);
    }

    private function phone(string $value): string
    {
        $digits = ltrim(preg_replace('/\D+/', '', $value), '0');

        return strlen($digits) === 11 && str_starts_with($digits, '34') ? substr($digits, 2) : $digits;
    }

    private function taxId(string $value): string
    {
        return preg_replace('/^ES(?=.{9}$)/', '', strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', $value)));
    }
}

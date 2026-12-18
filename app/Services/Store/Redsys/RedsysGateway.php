<?php

namespace App\Services\Store\Redsys;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * TPV virtual Redsys, firma HMAC_SHA256_V1: clave por pedido = 3DES-CBC (IV a
 * ceros) del número de pedido con la clave del comercio, y HMAC-SHA256 de los
 * parámetros en Base64. La respuesta llega en Base64 URL-safe.
 */
class RedsysGateway
{
    public const VERSION = 'HMAC_SHA256_V1';

    public function configured(): bool
    {
        return filled(config('store.redsys.merchant_code')) && filled(config('store.redsys.secret'));
    }

    public function bizum(): bool
    {
        return $this->configured() && (bool) config('store.redsys.bizum');
    }

    public function endpoint(): string
    {
        return $this->host().'/sis/realizarPago';
    }

    public function restEndpoint(): string
    {
        return $this->host().'/sis/rest/trataPeticionREST';
    }

    /** Número de pedido Redsys: 12 caracteres, los 4 primeros numéricos y único por intento. */
    public function newOrderNumber(): string
    {
        return str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT).Str::upper(Str::random(8));
    }

    /** @return array{Ds_SignatureVersion: string, Ds_MerchantParameters: string, Ds_Signature: string} */
    public function sign(array $parameters): array
    {
        $encoded = base64_encode(json_encode($parameters, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $order = (string) ($parameters['DS_MERCHANT_ORDER'] ?? '');

        return [
            'Ds_SignatureVersion' => self::VERSION,
            'Ds_MerchantParameters' => $encoded,
            'Ds_Signature' => base64_encode($this->mac($encoded, $order)),
        ];
    }

    /**
     * Comprueba la firma de una respuesta de Redsys (notificación o retorno).
     *
     * @return array<string, mixed> parámetros decodificados
     *
     * @throws RedsysSignatureException
     */
    public function verify(?string $version, ?string $parameters, ?string $signature): array
    {
        if ($version !== self::VERSION || blank($parameters) || blank($signature)) {
            throw new RedsysSignatureException('Respuesta de Redsys incompleta.');
        }
        $decoded = json_decode((string) base64_decode(strtr($parameters, '-_', '+/'), true), true);
        if (! is_array($decoded)) {
            throw new RedsysSignatureException('Parámetros de Redsys ilegibles.');
        }
        $decoded = array_change_key_case($decoded, CASE_LOWER);
        $order = (string) ($decoded['ds_order'] ?? '');
        $expected = strtr(base64_encode($this->mac($parameters, $order)), '+/', '-_');
        if ($order === '' || ! hash_equals($expected, strtr($signature, '+/', '-_'))) {
            throw new RedsysSignatureException('Firma de Redsys no válida.');
        }

        return $decoded;
    }

    public static function authorized(mixed $code): bool
    {
        return is_numeric($code) && (int) $code >= 0 && (int) $code <= 99;
    }

    /**
     * Devolución (operación 3) por la API REST sobre el pedido original.
     *
     * @return array<string, mixed> respuesta decodificada y verificada
     */
    public function refund(string $order, int $cents): array
    {
        $signed = $this->sign([
            'DS_MERCHANT_AMOUNT' => (string) $cents,
            'DS_MERCHANT_ORDER' => $order,
            'DS_MERCHANT_MERCHANTCODE' => (string) config('store.redsys.merchant_code'),
            'DS_MERCHANT_CURRENCY' => '978',
            'DS_MERCHANT_TRANSACTIONTYPE' => '3',
            'DS_MERCHANT_TERMINAL' => (string) config('store.redsys.terminal'),
        ]);
        $response = Http::asJson()->timeout(30)->post($this->restEndpoint(), $signed)->throw()->json();
        if (isset($response['errorCode'])) {
            throw new RuntimeException('Redsys rechazó la devolución ('.$response['errorCode'].').');
        }

        return $this->verify($response['Ds_SignatureVersion'] ?? null, $response['Ds_MerchantParameters'] ?? null, $response['Ds_Signature'] ?? null);
    }

    private function host(): string
    {
        return config('store.redsys.environment') === 'live' ? 'https://sis.redsys.es' : 'https://sis-t.redsys.es:25443';
    }

    private function mac(string $encodedParameters, string $order): string
    {
        $key = base64_decode((string) config('store.redsys.secret'), true);
        if ($key === false || $key === '') {
            throw new RuntimeException('La clave de Redsys no está configurada.');
        }
        $padded = str_pad($order, (int) (ceil(strlen($order) / 8) * 8), "\0");
        $orderKey = openssl_encrypt($padded, 'des-ede3-cbc', $key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, "\0\0\0\0\0\0\0\0");
        if ($orderKey === false) {
            throw new RuntimeException('No se pudo derivar la clave de Redsys.');
        }

        return hash_hmac('sha256', $encodedParameters, $orderKey, true);
    }
}

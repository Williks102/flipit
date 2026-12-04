<?php

namespace App\Services;

use App\Exceptions\PaystackException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Throwable;

class PaystackService
{
    /**
     * Paystack attend le montant "en sous-unité". En XOF il n'y a pas de sous-unité, mais la
     * documentation exige quand même de multiplier par 100 (la partie décimale est ignorée).
     */
    public static function toSubunit(int|float|string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    /** Signature HMAC-SHA512 du corps brut de la requête, avec la clé secrète. */
    public static function signature(string $rawBody, string $secret): string
    {
        return hash_hmac('sha512', $rawBody, $secret);
    }

    public static function isValidSignature(string $rawBody, ?string $header, ?string $secret): bool
    {
        if (blank($secret) || blank($header)) {
            return false;
        }

        return hash_equals(self::signature($rawBody, $secret), strtolower(trim($header)));
    }

    /**
     * @return array{authorization_url: string, access_code: string, reference: string}
     */
    public function initializeTransaction(string $email, int|float|string $amount, string $reference, array $metadata = []): array
    {
        $body = array_filter([
            'email' => $email,
            'amount' => self::toSubunit($amount),
            'currency' => config('flipit.currency'),
            'reference' => $reference,
            'callback_url' => config('services.paystack.callback_url') ?: url('/payment/return'),
            'metadata' => $metadata ?: null,
        ], fn ($v) => $v !== null);

        $data = $this->request('post', '/transaction/initialize', $body);

        foreach (['authorization_url', 'access_code', 'reference'] as $key) {
            if (empty($data[$key])) {
                throw new PaystackException('Réponse Paystack inattendue.');
            }
        }

        return $data;
    }

    /** Rembourse intégralement une transaction (la remboursement est mis en file par Paystack). */
    public function refund(string $reference, int|float|string|null $amount = null): array
    {
        // Sans montant, Paystack rembourse la transaction en entier
        return $this->request('post', '/refund', ['transaction' => $reference] + ($amount !== null ? ['amount' => self::toSubunit($amount)] : []));
    }

    private function client(): PendingRequest
    {
        $secret = config('services.paystack.secret_key');

        if (blank($secret)) {
            throw new PaystackException("Paystack n'est pas configuré.");
        }

        return Http::baseUrl(config('services.paystack.base_url'))
            ->withToken($secret)
            ->acceptJson()
            ->asJson()
            ->timeout(20);
    }

    private function request(string $method, string $path, array $body): array
    {
        try {
            $response = $this->client()->{$method}($path, $body);
        } catch (PaystackException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new PaystackException('Paystack est injoignable.', 0, $e);
        }

        if ($response->failed() || $response->json('status') !== true) {
            throw new PaystackException('Paystack a refusé la requête : '.($response->json('message') ?? $response->status()));
        }

        return $response->json('data') ?? [];
    }
}

<?php

namespace App\Services;

use App\Exceptions\FeexPayException;
use App\Models\Order;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * FeexPay (API v2) : encaissement Mobile Money par push USSD (requesttopay), lecture du statut, et
 * transferts (payouts) utilisés ici pour rembourser l'acheteur.
 */
class FeexPayService
{
    /** Réseaux de Côte d'Ivoire : code → libellé. */
    public const NETWORKS = [
        'mtn_ci' => 'MTN MoMo',
        'orange_ci' => 'Orange Money',
        'moov_ci' => 'Moov Money',
        'wave_ci' => 'Wave',
    ];

    /** Réseaux dont le paiement redirige vers une page (lien de paiement) et exige return_url / cancel_url. */
    public const REDIRECT_NETWORKS = ['wave_ci', 'orange_ci'];

    public static function isConfigured(): bool
    {
        return filled(config('services.feexpay.api_key')) && filled(config('services.feexpay.shop_id'));
    }

    /**
     * Numéro au format attendu par FeexPay : indicatif sans « + » (2250707000000).
     * Accepte 0707000000, +225 07 07 00 00 00, 2250707000000 ; null si le numéro n'est pas ivoirien valide.
     */
    public static function normalizePhone(string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (strlen($digits) === 10) {
            return '225'.$digits;
        }

        return strlen($digits) === 13 && str_starts_with($digits, '225') ? $digits : null;
    }

    /** Signature attendue : HMAC-SHA256 hex de « timestamp.delivery_id.corps_brut ». */
    public static function signature(string $timestamp, string $deliveryId, string $rawBody, string $secret): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$deliveryId.'.'.$rawBody, $secret);
    }

    /**
     * L'en-tête peut contenir plusieurs valeurs « v1=<hex> » séparées par des virgules (renouvellement du secret) :
     * une seule suffit. Comparaison en temps constant.
     *
     * @param  list<string>  $secrets
     */
    public static function isValidSignature(string $rawBody, ?string $header, ?string $timestamp, ?string $deliveryId, array $secrets): bool
    {
        if (blank($header) || blank($timestamp) || blank($deliveryId)) {
            return false;
        }

        $received = [];
        foreach (explode(',', $header) as $part) {
            $part = trim($part);
            if (str_starts_with($part, 'v1=')) {
                $received[] = strtolower(substr($part, 3));
            }
        }

        $valid = false;
        foreach (array_filter($secrets) as $secret) {
            $expected = self::signature($timestamp, $deliveryId, $rawBody, $secret);
            foreach ($received as $candidate) {
                $valid = hash_equals($expected, $candidate) || $valid;
            }
        }

        return $valid;
    }

    /**
     * Demande de paiement : le client reçoit un push USSD sur son téléphone.
     *
     * @return array{reference: string, status: string, payment_url: ?string}
     */
    public function requestToPay(Order $order, string $network, string $phone): array
    {
        $this->assertNetwork($network);

        $body = [
            'shop' => config('services.feexpay.shop_id'),
            'amount' => (int) round((float) $order->total_paid),
            'phoneNumber' => $phone,
            // FeexPay : sans caractères spéciaux et 30 caractères au plus
            'description' => 'Flipit'.substr(str_replace('-', '', (string) $order->id), -20),
        ];

        // Wave et Orange passent par une page de paiement : FeexPay exige alors les adresses de retour
        if (in_array($network, self::REDIRECT_NETWORKS, true)) {
            $returnUrl = config('services.feexpay.return_url') ?: url('/payment/return');
            $body['return_url'] = $returnUrl;
            $body['cancel_url'] = $returnUrl;
        }

        $data = $this->request('post', "/api/transactions/public/requesttopay/{$network}", $body);

        if (blank($data['reference'] ?? null)) {
            throw new FeexPayException('Réponse FeexPay inattendue.');
        }

        // Wave et Orange peuvent renvoyer un lien de paiement à ouvrir ; le nom du champ n'est pas documenté
        $url = null;
        foreach (['payment_url', 'paymentUrl', 'url', 'link', 'redirect_url'] as $key) {
            if (! empty($data[$key]) && is_string($data[$key]) && str_starts_with($data[$key], 'https://')) {
                $url = $data[$key];
                break;
            }
        }

        return ['reference' => (string) $data['reference'], 'status' => strtoupper((string) ($data['status'] ?? 'PENDING')), 'payment_url' => $url];
    }

    /**
     * État réel d'une transaction chez FeexPay : seule source de vérité (le corps d'un webhook n'est jamais cru seul).
     *
     * @return array{status: string, amount: int}
     */
    public function transactionStatus(string $reference): array
    {
        $data = $this->request('get', '/api/transactions/public/single/status/'.rawurlencode($reference));

        return ['status' => strtoupper((string) ($data['status'] ?? '')), 'amount' => (int) round((float) ($data['amount'] ?? 0))];
    }

    /**
     * Rembourse l'acheteur par un transfert vers le numéro qui a payé. Les frais du réseau de destination
     * sont déduits du montant par FeexPay.
     *
     * @return string référence du transfert
     */
    public function refund(Order $order, ?int $amount = null): string
    {
        if (blank($order->payer_network) || blank($order->payer_phone)) {
            throw new FeexPayException('Numéro de remboursement inconnu pour cette commande.');
        }
        $this->assertNetwork($order->payer_network);

        $amount ??= (int) round((float) $order->total_paid);

        try {
            $data = $this->request('post', "/api/payouts/public/{$order->payer_network}", [
                'amount' => $amount,
                'phoneNumber' => $order->payer_phone,
                'shop' => config('services.feexpay.shop_id'),
                'motif' => 'Remboursement Flip\'it',
                'callback_info' => ['order_id' => $order->id],
            ]);
        } catch (FeexPayException $e) {
            if (stripos($e->getMessage(), 'low balance') !== false) {
                $this->logBalanceAfterLowBalance($order, $amount);
            }

            throw $e;
        }

        if (blank($data['reference'] ?? null)) {
            throw new FeexPayException('Réponse FeexPay inattendue pour le remboursement.');
        }

        return (string) $data['reference'];
    }

    /** Solde de la boutique tel que l'API le voit (corps brut de la réponse). */
    public function balance(): array
    {
        // Délai court : c'est un diagnostic ajouté à une opération déjà en échec, il ne doit pas la rallonger
        return $this->request('get', '/api/balance/public/getByShop/'.config('services.feexpay.shop_id'), [], 5);
    }

    /**
     * FeexPay refuse un transfert pour « Low Balance » alors que le tableau de bord montre parfois assez d'argent :
     * on journalise le solde que l'API voit pour comprendre l'écart (jamais bloquant, jamais de secret).
     */
    private function logBalanceAfterLowBalance(Order $order, int $amount): void
    {
        try {
            $balance = json_encode($this->balance(), JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            $balance = 'illisible : '.$e->getMessage();
        }

        Log::warning('Remboursement FeexPay : solde insuffisant', [
            'order_id' => $order->id,
            'requested_amount' => $amount,
            'api_balance' => mb_substr((string) $balance, 0, 400),
        ]);
    }

    private function assertNetwork(string $network): void
    {
        if (! array_key_exists($network, self::NETWORKS)) {
            throw new FeexPayException('Réseau Mobile Money non pris en charge.');
        }
    }

    private function client(int $timeout = 25): PendingRequest
    {
        if (! self::isConfigured()) {
            throw new FeexPayException("FeexPay n'est pas configuré.");
        }

        return Http::baseUrl(config('services.feexpay.base_url'))
            ->withToken(config('services.feexpay.api_key'))
            ->acceptJson()
            ->asJson()
            ->timeout($timeout);
    }

    private function request(string $method, string $path, array $body = [], int $timeout = 25): array
    {
        try {
            $response = $method === 'get' ? $this->client($timeout)->get($path) : $this->client($timeout)->{$method}($path, $body);
        } catch (FeexPayException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new FeexPayException('FeexPay est injoignable.', 0, $e);
        }

        if ($response->failed()) {
            $message = $response->json('message');
            $message = is_array($message) ? implode(' ; ', array_map('strval', $message)) : (string) $message;

            // Le détail d'une erreur de validation est souvent hors de « message » : on garde le corps (tronqué,
            // numéros de téléphone masqués) pour que le journal dise quel champ est refusé
            $detail = preg_replace('/\d{8,}/', '***', mb_substr((string) $response->body(), 0, 400));

            throw new FeexPayException("FeexPay a refusé la requête (HTTP {$response->status()}) : ".($message !== '' ? $message : 'sans détail')." | {$detail}");
        }

        return $response->json() ?? [];
    }
}

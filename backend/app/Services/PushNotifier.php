<?php

namespace App\Services;

use App\Models\DeviceToken;
use App\Models\Message;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Notifications push Android envoyées directement à Firebase Cloud Messaging (API HTTP v1).
 * Sans FIREBASE_CREDENTIALS, tout est silencieusement désactivé.
 * Une notification ne doit JAMAIS faire échouer l'action qui l'a déclenchée : tout est protégé par try/catch.
 */
class PushNotifier
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    /** Notification liée à un nouveau message de conversation. */
    public function forMessage(Message $message): void
    {
        try {
            $message->loadMissing('conversation.item', 'conversation.buyer', 'conversation.seller');
            $conversation = $message->conversation;
            $recipientId = $conversation->buyer_id === $message->sender_id ? $conversation->seller_id : $conversation->buyer_id;
            $sender = $conversation->buyer_id === $message->sender_id ? $conversation->buyer : $conversation->seller;
            $title = $conversation->item?->title ?? "Flip'it";

            [$heading, $body] = match ($message->type) {
                'offer' => [($sender?->full_name ?? 'Un acheteur').' • offre', 'Propose '.number_format((float) $message->offer_amount, 0, ',', ' ')." FCFA pour « {$title} »"],
                'system' => ["Flip'it • {$title}", Str::limit((string) $message->content, 110)],
                default => [$sender?->full_name ?? 'Nouveau message', Str::limit((string) $message->content, 110)],
            };

            $this->dispatchTo($recipientId, $heading, $body, ['conversation_id' => $conversation->id]);
        } catch (Throwable $e) {
            Log::warning('push: message notification failed', ['error' => $e->getMessage()]);
        }
    }

    /** Notification directe à un utilisateur. */
    public function dispatchTo(string $userId, string $title, string $body, array $data = []): void
    {
        if (! $this->credentials()) {
            return;
        }

        if (config('flipit.push.after_response')) {
            dispatch(fn () => $this->sendNow($userId, $title, $body, $data))->afterResponse();
        } else {
            $this->sendNow($userId, $title, $body, $data);
        }
    }

    public function sendNow(string $userId, string $title, string $body, array $data = []): void
    {
        try {
            $credentials = $this->credentials();
            $tokens = DeviceToken::where('user_id', $userId)->pluck('token')->all();
            if (! $credentials || $tokens === []) {
                return;
            }

            $access = $this->accessToken($credentials);
            $url = "https://fcm.googleapis.com/v1/projects/{$credentials['project_id']}/messages:send";

            foreach ($tokens as $token) {
                $response = Http::timeout(5)->withToken($access)->acceptJson()->post($url, ['message' => [
                    'token' => $token,
                    'notification' => ['title' => $title, 'body' => $body],
                    // FCM n'accepte que des chaînes dans « data »
                    'data' => array_map('strval', $data),
                    'android' => ['priority' => 'HIGH', 'notification' => ['channel_id' => 'default', 'sound' => 'default']],
                ]]);

                if ($response->successful()) {
                    continue;
                }
                // Jeton révoqué (application désinstallée) : on l'oublie
                $code = collect($response->json('error.details', []))->pluck('errorCode')->filter()->first();
                if ($code === 'UNREGISTERED' || $response->json('error.status') === 'NOT_FOUND') {
                    DeviceToken::where('token', $token)->delete();
                } else {
                    Log::warning('push: FCM refused a message', ['status' => $response->status(), 'error' => $response->json('error.status')]);
                }
            }
        } catch (Throwable $e) {
            Log::warning('push: send failed', ['error' => $e->getMessage()]);
        }
    }

    /** Compte de service Firebase : JSON brut ou encodé en base64, fourni uniquement par l'environnement. */
    private function credentials(): ?array
    {
        $raw = config('flipit.push.firebase_credentials');
        if (! $raw) {
            return null;
        }
        $json = str_starts_with(trim($raw), '{') ? $raw : base64_decode($raw, true);
        $data = $json ? json_decode($json, true) : null;

        return is_array($data) && isset($data['project_id'], $data['client_email'], $data['private_key']) ? $data : null;
    }

    /** Jeton OAuth2 (1 h) obtenu en signant un JWT avec la clé du compte de service. */
    private function accessToken(array $credentials): string
    {
        return Cache::remember('fcm_access_token', now()->addMinutes(50), function () use ($credentials) {
            $b64 = fn (string $v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
            $now = time();
            $unsigned = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$b64(json_encode([
                'iss' => $credentials['client_email'], 'scope' => self::SCOPE, 'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $now, 'exp' => $now + 3600,
            ]));
            openssl_sign($unsigned, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256);

            $response = Http::asForm()->timeout(5)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $unsigned.'.'.$b64($signature),
            ])->throw();

            return $response->json('access_token');
        });
    }
}

<?php

namespace App\Services;

use RuntimeException;

/**
 * Upload direct mobile -> Cloudinary : l'API ne signe que les paramètres d'upload
 * et construit elle-même les URL des images (jamais d'URL fournie par le client).
 */
class CloudinaryService
{
    /** Carte du deck de swipe (plein écran de téléphone, ratio ~2:3) : nette mais légère. */
    private const THUMB_TRANSFORM = 'c_fill,g_auto,w_800,h_1200,q_auto,f_webp';

    /** Vue détail : haute définition, plafonnée. */
    private const FULL_TRANSFORM = 'c_limit,w_1600,h_2000,q_auto:good,f_webp';

    /**
     * Valeur de configuration nettoyée : un espace, un retour à la ligne ou des guillemets collés avec la
     * variable dans le tableau de bord de l'hébergeur ne doivent pas casser l'adresse ou la signature.
     */
    private function setting(string $key): string
    {
        return trim((string) config("services.cloudinary.{$key}"), " \t\n\r\0\x0B\"'");
    }

    public function isConfigured(): bool
    {
        return filled($this->setting('cloud_name'))
            && filled($this->setting('api_key'))
            && filled($this->setting('api_secret'));
    }

    /** Noms (jamais les valeurs) des variables de configuration absentes : pour les logs et le diagnostic. */
    public function missingConfig(): array
    {
        return collect(['cloud_name' => 'CLOUDINARY_CLOUD_NAME', 'api_key' => 'CLOUDINARY_API_KEY', 'api_secret' => 'CLOUDINARY_API_SECRET'])
            ->filter(fn ($env, $key) => blank($this->setting($key)))
            ->values()
            ->all();
    }

    /** Une photo hébergée chez nous (et non une photo de démonstration externe) peut voir ses URL recalculées. */
    public function owns(string $publicId): bool
    {
        return $this->isConfigured() && str_starts_with($publicId, trim((string) config('services.cloudinary.items_folder'), '/ ').'/');
    }

    /** Dossier privé des pièces d'identité d'un vendeur : flipit/ids/<user_id> (livraison « authenticated »). */
    public function identityFolderFor(string $userId): string
    {
        return 'flipit/ids/'.$userId;
    }

    /** Identifiant public valide pour une pièce d'identité de ce vendeur. */
    public function identityPublicIdPattern(string $userId): string
    {
        return '/^'.preg_quote($this->identityFolderFor($userId), '/').'\/[A-Za-z0-9_-]{1,100}$/';
    }

    /**
     * Upload signé d'une pièce d'identité : type « authenticated », donc jamais accessible par une simple URL publique.
     *
     * @return array<string, mixed>
     */
    public function signIdentityUpload(string $userId, ?int $timestamp = null): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Cloudinary n\'est pas configuré.');
        }

        $params = ['folder' => $this->identityFolderFor($userId), 'timestamp' => $timestamp ?? time(), 'type' => 'authenticated'];

        return [
            'cloud_name' => $this->setting('cloud_name'),
            'api_key' => $this->setting('api_key'),
            'timestamp' => $params['timestamp'],
            'folder' => $params['folder'],
            'type' => 'authenticated',
            'signature' => $this->sign($params),
            'upload_url' => 'https://api.cloudinary.com/v1_1/'.$this->setting('cloud_name').'/image/upload',
        ];
    }

    /**
     * URL de consultation (administrateur) d'une pièce « authenticated » : signature = 8 premiers caractères du SHA-1 en
     * base64 URL-safe de « identifiant.jpg » + secret (https://cloudinary.com/documentation/control_access_to_media).
     */
    public function signedIdentityUrl(string $publicId): string
    {
        $path = $publicId.'.jpg';
        $signature = substr(strtr(base64_encode(sha1($path.$this->setting('api_secret'), true)), '+/', '-_'), 0, 8);

        return sprintf('https://res.cloudinary.com/%s/image/authenticated/s--%s--/%s', $this->setting('cloud_name'), $signature, $path);
    }

    /** Supprime une pièce d'identité chez Cloudinary (après décision). Sans effet bloquant : renvoie false en cas d'échec. */
    public function destroyIdentity(string $publicId): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        try {
            $params = ['public_id' => $publicId, 'timestamp' => time(), 'type' => 'authenticated'];
            $response = \Illuminate\Support\Facades\Http::asForm()->timeout(10)->post(
                'https://api.cloudinary.com/v1_1/'.$this->setting('cloud_name').'/image/destroy',
                $params + ['api_key' => $this->setting('api_key'), 'signature' => $this->sign($params)],
            );

            return $response->successful() && $response->json('result') === 'ok';
        } catch (\Throwable) {
            return false;
        }
    }

    /** Dossier réservé à un vendeur, ex : flipit/items/<user_id>. */
    public function folderFor(string $userId): string
    {
        return trim((string) config('services.cloudinary.items_folder'), '/ ').'/'.$userId;
    }

    /**
     * Paramètres d'un upload signé (https://cloudinary.com/documentation/authentication_signatures).
     *
     * @return array{cloud_name: string, api_key: string, timestamp: int, folder: string, signature: string, upload_url: string}
     */
    public function signUpload(string $userId, ?int $timestamp = null): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Cloudinary n\'est pas configuré.');
        }

        $params = [
            'folder' => $this->folderFor($userId),
            'timestamp' => $timestamp ?? time(),
        ];

        return [
            'cloud_name' => $this->setting('cloud_name'),
            'api_key' => $this->setting('api_key'),
            'timestamp' => $params['timestamp'],
            'folder' => $params['folder'],
            'signature' => $this->sign($params),
            'upload_url' => 'https://api.cloudinary.com/v1_1/'.$this->setting('cloud_name').'/image/upload',
        ];
    }

    /** Un identifiant public est valide s'il se trouve dans le dossier du vendeur. */
    public function publicIdPattern(string $userId): string
    {
        return '/^'.preg_quote($this->folderFor($userId), '/').'\/[A-Za-z0-9_-]{1,100}$/';
    }

    /**
     * @return array{public_id: string, thumb_url: string, full_url: string}
     */
    public function imageFor(string $publicId): array
    {
        return [
            'public_id' => $publicId,
            'thumb_url' => $this->url($publicId, self::THUMB_TRANSFORM),
            'full_url' => $this->url($publicId, self::FULL_TRANSFORM),
        ];
    }

    private function url(string $publicId, string $transformation): string
    {
        return sprintf(
            'https://res.cloudinary.com/%s/image/upload/%s/%s',
            $this->setting('cloud_name'),
            $transformation,
            $publicId
        );
    }

    /** SHA-1 des paramètres triés (a=b&c=d) suivis du secret d'API. */
    private function sign(array $params): string
    {
        ksort($params);

        $toSign = collect($params)->map(fn ($v, $k) => "{$k}={$v}")->implode('&');

        return sha1($toSign.$this->setting('api_secret'));
    }
}

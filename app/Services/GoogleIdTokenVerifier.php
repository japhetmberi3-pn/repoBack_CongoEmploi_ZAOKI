<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Vérification d'un jeton d'identité Google (ID token, JWT signé RS256) reçu du bouton
 * « Se connecter avec Google » du frontend.
 *
 * Contrôles : signature (certificats publics de Google, mis en cache), émetteur, destinataire
 * (= notre identifiant client), dates de validité et adresse e-mail vérifiée par Google.
 * Aucune dépendance externe : OpenSSL suffit.
 *
 * @see https://developers.google.com/identity/gsi/web/guides/verify-google-id-token
 */
class GoogleIdTokenVerifier
{
    private const CERTS_URL = 'https://www.googleapis.com/oauth2/v1/certs';

    private const ISSUERS = ['accounts.google.com', 'https://accounts.google.com'];

    private const LEEWAY_SECONDS = 60;

    /**
     * @return array{sub: string, email: string, given_name?: string, family_name?: string, name?: string, picture?: string}
     *
     * @throws ValidationException
     */
    public function verify(string $jwt): array
    {
        $clientId = config('services.google.client_id');

        if (! $clientId) {
            $this->fail("La connexion avec Google n'est pas encore disponible.");
        }

        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            $this->fail();
        }

        [$header64, $payload64, $signature64] = $parts;
        $header = json_decode($this->base64UrlDecode($header64), true);
        $payload = json_decode($this->base64UrlDecode($payload64), true);
        $signature = $this->base64UrlDecode($signature64);

        if (! is_array($header) || ! is_array($payload) || ($header['alg'] ?? null) !== 'RS256' || empty($header['kid'])) {
            $this->fail();
        }

        // Clé inconnue : Google a pu faire tourner ses clés, on recharge une fois
        $certificate = $this->certificates()[$header['kid']] ?? $this->certificates(refresh: true)[$header['kid']] ?? null;

        if (! $certificate || openssl_verify("$header64.$payload64", $signature, $certificate, OPENSSL_ALGO_SHA256) !== 1) {
            $this->fail();
        }

        $now = time();
        $audiences = (array) ($payload['aud'] ?? []);

        if (! in_array($payload['iss'] ?? null, self::ISSUERS, true)
            || ! in_array($clientId, $audiences, true)
            || (int) ($payload['exp'] ?? 0) < $now - self::LEEWAY_SECONDS
            || (int) ($payload['iat'] ?? 0) > $now + self::LEEWAY_SECONDS
            || empty($payload['sub'])
            || empty($payload['email'])) {
            $this->fail();
        }

        if (! filter_var($payload['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $this->fail("Votre adresse Google n'est pas vérifiée. Vérifiez-la auprès de Google ou inscrivez-vous avec un mot de passe.");
        }

        return $payload;
    }

    /** Certificats publics de Google, indexés par identifiant de clé (kid). */
    protected function certificates(bool $refresh = false): array
    {
        if ($refresh) {
            Cache::forget('google:oauth-certs');
        }

        try {
            return Cache::remember('google:oauth-certs', now()->addHour(), fn () => Http::timeout(5)->get(self::CERTS_URL)->throw()->json());
        } catch (Throwable) {
            $this->fail('Google est momentanément injoignable. Réessayez dans un instant.');
        }
    }

    private function base64UrlDecode(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/').str_repeat('=', (4 - strlen($value) % 4) % 4), true);
    }

    private function fail(string $message = 'Connexion Google invalide ou expirée. Réessayez.'): never
    {
        throw ValidationException::withMessages(['credential' => $message]);
    }
}

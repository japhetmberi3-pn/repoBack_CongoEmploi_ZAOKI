<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Notifications\AccountBlocked;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Cache;

/**
 * Protection contre les essais de mots de passe :
 *  - échecs 1 à 4 : « identifiants incorrects », nombre d'essais restants ;
 *  - 5e échec      : connexion suspendue 1 minute ;
 *  - échec suivant : compte bloqué, déblocage par « mot de passe oublié » ou par l'équipe.
 * Une connexion réussie remet le compteur à zéro.
 *
 * Les adresses inconnues suivent exactement le même parcours (compteur en cache) : les réponses
 * ne permettent pas de savoir si une adresse est inscrite sur ZAOKI.
 */
class LoginGuard
{
    public const MAX_ATTEMPTS = 5;

    public const LOCK_SECONDS = 60;

    private const UNKNOWN_TTL = 86400; // suivi des adresses inconnues : 24 h

    public const BLOCKED_MESSAGE = 'Compte bloqué après trop de tentatives de connexion. Cliquez sur « Mot de passe oublié » pour le débloquer en choisissant un nouveau mot de passe.';

    /** Refuse la tentative avant même de vérifier le mot de passe si le compte est bloqué ou en attente. */
    public function ensureCanAttempt(string $email, ?User $user): void
    {
        $state = $this->state($email, $user);

        if ($state['blocked']) {
            $this->fail(self::BLOCKED_MESSAGE, ['blocked' => true]);
        }

        if ($state['wait'] > 0) {
            $this->fail(
                "Trop de tentatives. Patientez {$state['wait']} seconde(s) avant de réessayer. Attention : un nouvel échec bloquera le compte.",
                ['retry_after' => $state['wait']],
            );
        }
    }

    /** Enregistre un échec et lève l'erreur adaptée à l'étape atteinte. */
    public function recordFailure(string $email, ?User $user): never
    {
        $attempts = $this->state($email, $user)['attempts'] + 1;

        if ($attempts > self::MAX_ATTEMPTS) {
            $this->save($email, $user, $attempts, blocked: true);
            $this->fail(self::BLOCKED_MESSAGE, ['blocked' => true]);
        }

        if ($attempts === self::MAX_ATTEMPTS) {
            $this->save($email, $user, $attempts, lockedUntil: now()->addSeconds(self::LOCK_SECONDS));
            $this->fail(
                'Identifiants incorrects. Après '.self::MAX_ATTEMPTS.' échecs, la connexion est suspendue 1 minute. Attention : un nouvel échec bloquera le compte.',
                ['retry_after' => self::LOCK_SECONDS],
            );
        }

        $this->save($email, $user, $attempts);
        $left = self::MAX_ATTEMPTS - $attempts;

        $this->fail("Identifiants incorrects. Il vous reste $left tentative(s) avant une suspension d'une minute.", ['attempts_left' => $left]);
    }

    public function clear(string $email, User $user): void
    {
        Cache::forget($this->key($email));
        $user->forceFill(['failed_login_attempts' => 0, 'status' => AccountStatus::Active, 'locked_until' => null]);
    }

    /** @return array{attempts: int, wait: int, blocked: bool} */
    private function state(string $email, ?User $user): array
    {
        if ($user) {
            return [
                'attempts' => (int) $user->failed_login_attempts,
                // Même calcul (secondes entières) que pour une adresse inconnue : réponses indiscernables
                'wait' => $user->isLocked() ? max(0, $user->locked_until->getTimestamp() - now()->getTimestamp()) : 0,
                'blocked' => $user->isBlocked(),
            ];
        }

        $c = Cache::get($this->key($email), ['attempts' => 0, 'locked_until' => null, 'blocked' => false]);
        $wait = $c['locked_until'] ? max(0, $c['locked_until'] - now()->getTimestamp()) : 0;

        return ['attempts' => $c['attempts'], 'wait' => $wait, 'blocked' => $c['blocked']];
    }

    private function save(string $email, ?User $user, int $attempts, $lockedUntil = null, bool $blocked = false): void
    {
        if (! $user) {
            Cache::put($this->key($email), [
                'attempts' => $attempts,
                'locked_until' => $lockedUntil?->getTimestamp(),
                'blocked' => $blocked,
            ], self::UNKNOWN_TTL);

            return;
        }

        $user->forceFill([
            'failed_login_attempts' => $attempts,
            'status' => $blocked ? AccountStatus::Blocked : ($lockedUntil ? AccountStatus::Locked : $user->status),
            'locked_until' => $lockedUntil,
        ])->save();

        if ($blocked) {
            // Le compte bloqué ne peut plus utiliser ses sessions ouvertes ; le titulaire est prévenu par e-mail
            $user->tokens()->delete();
            AuditLogger::log('user.blocked_after_failed_logins', $user, [], ['attempts' => $attempts], 'Trop de tentatives de connexion');
            $user->notify(new AccountBlocked);
        }
    }

    private function key(string $email): string
    {
        return 'login-guard:'.sha1(strtolower($email));
    }

    /** Réponse 422 au format habituel des erreurs de validation, avec des indications pour le frontend. */
    private function fail(string $message, array $meta = []): never
    {
        throw new HttpResponseException(response()->json([
            'message' => $message,
            'errors' => ['email' => [$message]],
            ...$meta,
        ], 422, isset($meta['retry_after']) ? ['Retry-After' => $meta['retry_after']] : []));
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\CandidateProfile;
use App\Models\Role;
use App\Models\User;
use App\Notifications\AccountRegistered;
use App\Services\AuditLogger;
use App\Services\GoogleIdTokenVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * « Continuer avec Google » : connexion, liaison d'un compte existant ou inscription.
 *
 * 1. Compte déjà lié (google_id) ou même adresse e-mail → connexion (le compte est lié au passage).
 * 2. Nouvelle adresse → `needs_registration: true` tant que le type de compte et les CGU ne sont pas fournis,
 *    puis création du compte avec les mêmes règles que l'inscription classique (e-mail déjà vérifié par Google).
 */
class GoogleAuthController extends Controller
{
    public function __construct(private GoogleIdTokenVerifier $google) {}

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'credential' => ['required', 'string', 'max:4096'],
            'account_type' => ['nullable', Rule::in([AccountType::Candidate->value, AccountType::Recruiter->value])],
            'accept_terms' => ['nullable', 'boolean'],
            'accept_privacy' => ['nullable', 'boolean'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $claims = $this->google->verify($data['credential']);
        $email = strtolower($claims['email']);
        [$firstName, $lastName] = $this->names($claims);

        $user = User::where('google_id', $claims['sub'])->first() ?? User::where('email', $email)->first();
        $created = false;

        if (! $user) {
            if (User::onlyTrashed()->where('email', $email)->exists()) {
                throw ValidationException::withMessages(['credential' => 'Ce compte a été supprimé. Contactez le support pour le réactiver.']);
            }

            // Première connexion : il faut le type de compte et l'acceptation des conditions
            if (empty($data['account_type']) || ! $request->boolean('accept_terms') || ! $request->boolean('accept_privacy')) {
                return response()->json([
                    'needs_registration' => true,
                    'message' => 'Choisissez votre type de compte et acceptez les conditions pour terminer votre inscription.',
                    'profile' => ['email' => $email, 'first_name' => $firstName, 'last_name' => $lastName],
                ]);
            }

            $user = $this->register($claims['sub'], $email, $firstName, $lastName, $data['account_type']);
            $created = true;
        } else {
            if ($user->status === AccountStatus::Suspended) {
                throw ValidationException::withMessages(['credential' => 'Votre compte est suspendu. Contactez le support.']);
            }

            if (! $user->google_id) {
                $user->forceFill(['google_id' => $claims['sub']]);
                AuditLogger::log('user.google_linked', $user);
            }

            // Comme « mot de passe oublié », Google prouve la propriété de l'adresse : un compte bloqué
            // ou verrouillé après trop d'échecs de mot de passe est débloqué, et c'est tracé
            if (in_array($user->status, [AccountStatus::Blocked, AccountStatus::Locked], true)) {
                AuditLogger::log('user.unblocked_by_google', $user);
            }

            // Google garantit la propriété de l'adresse : elle est considérée comme vérifiée
            if (! $user->email_verified_at) {
                $user->forceFill(['email_verified_at' => now()]);
            }
        }

        $user->forceFill([
            'failed_login_attempts' => 0,
            'status' => AccountStatus::Active,
            'locked_until' => null,
            'last_login_at' => now(),
        ])->save();

        return response()->json([
            'created' => $created,
            'message' => $created ? 'Compte créé avec Google. Bienvenue sur ZAOKI !' : 'Connexion réussie.',
            'token' => $user->createToken($data['device_name'] ?? 'web-google')->plainTextToken,
            'user' => new UserResource($user->load('roles')),
        ], $created ? 201 : 200);
    }

    private function register(string $googleId, string $email, string $firstName, string $lastName, string $accountType): User
    {
        $user = DB::transaction(function () use ($googleId, $email, $firstName, $lastName, $accountType) {
            $user = User::create([
                'name' => trim("$firstName $lastName") ?: Str::before($email, '@'),
                'email' => $email,
                // Pas de mot de passe choisi : valeur aléatoire ; « mot de passe oublié » permet d'en définir un
                'password' => Str::password(40),
                'account_type' => $accountType,
            ]);

            $user->forceFill([
                'google_id' => $googleId,
                'email_verified_at' => now(),
                'terms_accepted_at' => now(),
                'terms_version' => config('zaoki.legal.terms_version'),
                'privacy_accepted_at' => now(),
                'privacy_version' => config('zaoki.legal.privacy_version'),
            ])->save();

            if ($accountType === AccountType::Candidate->value) {
                $user->assignRole(Role::CANDIDATE);
                $user->candidateProfile()->save(new CandidateProfile([
                    'first_name' => $firstName ?: Str::before($email, '@'),
                    'last_name' => $lastName,
                ]));
            } else {
                $user->assignRole(Role::RECRUITER);
            }

            return $user;
        });

        AuditLogger::log('user.registered_with_google', $user, [], ['account_type' => $accountType]);
        $user->notify(new AccountRegistered($accountType === AccountType::Recruiter->value));

        return $user;
    }

    /** Prénom et nom fournis par Google (repli : découpe du nom complet). */
    private function names(array $claims): array
    {
        $first = trim((string) ($claims['given_name'] ?? ''));
        $last = trim((string) ($claims['family_name'] ?? ''));

        if ($first === '' && $last === '' && ! empty($claims['name'])) {
            $parts = preg_split('/\s+/', trim($claims['name']), 2);
            [$first, $last] = [$parts[0] ?? '', $parts[1] ?? ''];
        }

        return [mb_substr($first, 0, 100), mb_substr($last, 0, 100)];
    }
}

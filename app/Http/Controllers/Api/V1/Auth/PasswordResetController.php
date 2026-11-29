<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\AccountStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    public function forgot(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        Password::sendResetLink(['email' => strtolower($request->email)]);

        // Réponse identique que l'adresse existe ou non (pas d'énumération de comptes)
        return response()->json(['message' => 'Si un compte existe pour cette adresse, un lien de réinitialisation a été envoyé.']);
    }

    public function reset(Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                // Nouveau mot de passe = déblocage d'un compte bloqué ou verrouillé après trop de tentatives
                $wasBlocked = in_array($user->status, [AccountStatus::Blocked, AccountStatus::Locked], true);
                $user->forceFill(['password' => $password, 'failed_login_attempts' => 0, 'locked_until' => null])->save();

                if ($wasBlocked) {
                    $user->forceFill(['status' => AccountStatus::Active])->save();
                    AuditLogger::log('user.unblocked_by_password_reset', $user);
                }

                $user->tokens()->delete(); // révoque toutes les sessions existantes
                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'Lien de réinitialisation invalide ou expiré.']);
        }

        return response()->json(['message' => 'Mot de passe réinitialisé. Vous pouvez vous connecter.']);
    }
}

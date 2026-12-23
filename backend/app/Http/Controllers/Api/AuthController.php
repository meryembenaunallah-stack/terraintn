<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterUserRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** Retourne le jeton CSRF de la session courante. */
    public function csrfToken(Request $request): JsonResponse
    {
        return response()->json(['token' => $request->session()->token()]);
    }

    /** Retourne les informations de base de l'utilisateur connecté. */
    public function currentUser(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->userSummary($request->user()) + ['phone' => $request->user()->phone]]);
    }

    /** Authentifie un utilisateur avec son adresse e-mail et son mot de passe. */
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => ['Les identifiants saisis sont incorrects.'],
            ]);
        }

        $request->session()->regenerate();

        return response()->json(['user' => $this->userSummary($request->user())]);
    }

    /** Crée un compte, connecte le nouvel utilisateur et ouvre sa session. */
    public function register(RegisterUserRequest $request): JsonResponse
    {
        $user = User::create($request->safe()->only(['name', 'email', 'phone', 'role', 'password']));
        Auth::login($user);
        $request->session()->regenerate();

        return response()->json(['user' => $this->userSummary($user)], 201);
    }

    /** Ferme la session courante et invalide son jeton CSRF. */
    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Vous êtes déconnecté.']);
    }

    /** Construit la représentation utilisateur partagée par les réponses d'authentification. */
    private function userSummary(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role,
            'onboarding_completed_at' => $user->onboarding_completed_at?->toISOString(),
            'default_city_id' => $user->default_city_id,
            'preferred_sport_id' => $user->preferred_sport_id,
        ];
    }
}

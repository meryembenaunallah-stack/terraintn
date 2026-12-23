<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterUserRequest;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /** Affiche le formulaire de création de compte. */
    public function create(): View
    {
        return view('auth.register');
    }

    /** Crée le compte validé, déclenche l'événement d'inscription et connecte l'utilisateur. */
    public function store(RegisterUserRequest $request): RedirectResponse
    {
        $user = User::create($request->safe()->only(['name', 'email', 'phone', 'role', 'password']));

        event(new Registered($user));

        Auth::login($user);

        return redirect(route('home', absolute: false));
    }
}

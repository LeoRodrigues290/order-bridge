<?php

namespace App\Http\Controllers\Panel;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

final class SessionController
{
    public function show(#[CurrentUser] User $user): JsonResponse
    {
        return response()->json(['name' => $user->name, 'email' => $user->email, 'role' => $user->role]);
    }

    public function store(Request $request): Response
    {
        // Only a browser on the same host gets a session.
        abort_unless($request->hasSession(), 400, 'Sign in from the panel.');

        $credentials = $request->validate(['email' => ['required', 'string'], 'password' => ['required', 'string']]);

        if (! Auth::guard('web')->attempt($credentials)) {
            throw ValidationException::withMessages(['email' => 'The email or the password is wrong.']);
        }

        $request->session()->regenerate();

        return response()->noContent();
    }

    public function destroy(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}

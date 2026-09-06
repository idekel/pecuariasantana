<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    /**
     * Create a new worker account. Only users with the owner role may do this.
     *
     * The created user always has the worker role and starts with an unverified
     * email address; a verification link is sent to the given address.
     */
    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->isOwner(), 403, 'Only users with the owner role can create users.');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', Password::defaults()],
        ]);

        $user = User::make([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'password' => $data['password'],
        ]);
        $user->role = UserRole::Worker;
        $user->save();

        $user->sendEmailVerificationNotification();

        return response()->json(['user' => $user], Response::HTTP_CREATED);
    }
}

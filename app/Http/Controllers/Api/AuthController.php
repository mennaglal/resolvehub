<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Auth\LoginRequest;
use App\Http\Requests\Api\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(RegisterRequest $request)
    {
        $attributes = collect($request->safe()->except('password_confirmation'))
            ->filter(fn ($value) => $value !== null)
            ->all();

        $user = new User($attributes);

        // Role is never mass-assigned: every self-registered user is a customer.
        $user->role = Role::Customer;
        $user->save();

        // Load DB defaults (e.g. locale) so the response is complete.
        $user->refresh();

        return ApiResponse::success(
            data: $this->authPayload($user, $request),
            message: 'Account created successfully.',
            status: 201
        );
    }

    public function login(LoginRequest $request)
    {
        $credentials = $request->validated();

        $user = User::where('email', $credentials['email'])->first();

        // Hash::check (instead of Auth::attempt) keeps the API stateless: no session guard involved.
        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            return ApiResponse::error(
                message: 'The provided credentials are incorrect.',
                errors: [
                    'email' => ['The provided credentials are incorrect.'],
                ],
                status: 422
            );
        }

        return ApiResponse::success(
            data: $this->authPayload($user, $request),
            message: 'Login successful.'
        );
    }

    public function me(Request $request)
    {
        return ApiResponse::success(
            data: (new UserResource($request->user()))->resolve($request),
            message: 'Profile retrieved successfully.'
        );
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return ApiResponse::success(
            message: 'Logout successful.'
        );
    }

    private function authPayload(User $user, Request $request): array
    {
        return [
            'user' => (new UserResource($user))->resolve($request),
            'token' => $user->createToken('auth-token')->plainTextToken,
            'token_type' => 'Bearer',
        ];
    }
}

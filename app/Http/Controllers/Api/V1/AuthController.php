<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\QueryException;

class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            [$user, $plainToken] = DB::transaction(function () use ($data) {
                $user = User::create([
                    'name' => $data['name'],
                    'email' => mb_strtolower($data['email']),
                    'password_hash' => Hash::make($data['password']),
                    'account_status' => 'active',
                ]);

                // Role is assigned by backend. Never accept a role from registration input.
                $user->assignRole('user');
                $token = $user->createToken($data['device_name'] ?? 'Android device', ['mobile'])->plainTextToken;

                return [$user->load('roles'), $token];
            });
        } catch (QueryException $exception) {
            // Protect against a race on the case-insensitive unique email index.
            if ($exception->getCode() === '23505') {
                throw ValidationException::withMessages(['email' => 'Email sudah digunakan.']);
            }
            throw $exception;
        }

        return response()->json([
            'data' => [
                'user' => new UserResource($user),
                'token' => $plainToken,
                'token_type' => 'Bearer',
            ],
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($data['email'])])->first();

        if (!$user || $user->account_status !== 'active' || !Hash::check($data['password'], $user->password_hash)) {
            return response()->json([
                'error' => [
                    'code' => 'INVALID_CREDENTIALS',
                    'message' => 'Email atau password tidak sesuai.',
                ],
            ], 401);
        }

        $token = $user->createToken($data['device_name'] ?? 'Android device', ['mobile'])->plainTextToken;

        return response()->json([
            'data' => [
                'user' => new UserResource($user->load('roles')),
                'token' => $token,
                'token_type' => 'Bearer',
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $currentToken = $request->user()->currentAccessToken();
        if ($currentToken && method_exists($currentToken, 'delete')) {
            $currentToken->delete();
        }

        return response()->json(['message' => 'Logout berhasil.']);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load('roles'));
    }

    public function updateProfile(UpdateProfileRequest $request): UserResource
    {
        $user = $request->user();
        $user->fill($request->validated());
        $user->save();

        return new UserResource($user->load('roles'));
    }
}

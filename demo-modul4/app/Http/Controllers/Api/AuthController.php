<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\JwtTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AuthController extends Controller
{
    public function __construct(private readonly JwtTokenService $tokens)
    {
    }

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'password_confirmation' => ['sometimes', 'required', 'same:password'],
            'role' => ['sometimes', 'string', Rule::in(['user', 'creator'])],
        ]);
        $role = $data['role'] ?? 'user';

        if ($role === 'creator' && ! $this->tokens->authenticate($request->bearerToken())?->isAdmin()) {
            return response()->json([
                'message' => 'Hanya admin yang dapat mendaftarkan creator.',
            ], 403);
        }

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'role' => $role,
        ]);

        return response()->json([
            'user' => $this->userData($user),
            ...$this->tokens->issue($user),
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! $user->password || ! Hash::check($credentials['password'], $user->password)) {
            return response()->json([
                'message' => 'Email atau password salah.',
            ], 401);
        }

        return response()->json([
            'user' => $this->userData($user),
            ...$this->tokens->issue($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->tokens->revoke($request);

        return response()->json([
            'message' => 'Logout berhasil. Token tidak dapat digunakan kembali.',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->userData($request->user()),
        ]);
    }

    private function userData(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
        ];
    }
}

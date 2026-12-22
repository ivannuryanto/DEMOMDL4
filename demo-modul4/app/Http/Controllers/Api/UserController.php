<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\MediaResource;
use App\Http\Resources\UserResource;
use App\Models\Media;
use App\Models\User;
use App\Services\JwtTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;

class UserController extends Controller
{
    public function __construct(private readonly JwtTokenService $tokens)
    {
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $users = User::query()
            ->when($request->filled('search'), function ($query) use ($request) {
                $query->where('name', 'like', '%' . trim((string) $request->query('search')) . '%');
            })
            ->with('collections:id,title,description,genre,episodes,release_year,type')
            ->orderBy('id')
            ->get();

        return UserResource::collection($users);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreUserRequest $request): JsonResponse
    {
        $data = $request->validated();
        $role = $data['role'] ?? 'user';

        if ($role === 'creator' && ! $request->user()?->isAdmin()) {
            return response()->json([
                'message' => 'Hanya admin yang dapat membuat akun creator.',
            ], 403);
        }

        $user = User::create([
            ...$data,
            'role' => $role,
        ]);

        return (new UserResource($user))
            ->additional($this->tokens->issue($user))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Display the specified resource.
     */
    public function show(User $user): UserResource
    {
        $user->load('collections:id,title,description,genre,episodes,release_year,type');

        return new UserResource($user);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $user->update($request->validated());

        return new UserResource($user);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(User $user): JsonResponse
    {
        $user->delete();

        return response()->json([
            'message' => 'User berhasil dihapus.',
        ]);
    }

    public function favorites(User $user): JsonResponse
    {
        $this->authorizeCollectionAccess($user);

        $collections = $user->collections()
            ->orderBy('media.id')
            ->get();

        return response()->json([
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                ],
                'collections' => MediaResource::collection($collections)->resolve(),
            ],
        ]);
    }

    public function collections(User $user): JsonResponse
    {
        return $this->favorites($user);
    }

    public function addFavorite(User $user, Media $media): JsonResponse
    {
        $this->authorizeCollectionAccess($user);

        if ($user->collections()->where('media.id', $media->id)->exists()) {
            return response()->json([
                'message' => 'Media sudah ditambahkan ke koleksi pengguna ini.',
            ], 409);
        }

        $user->collections()->syncWithoutDetaching([$media->id]);

        return response()->json([
            'message' => 'Media berhasil ditambahkan ke koleksi.',
            'data' => new MediaResource($media),
        ]);
    }

    public function addToCollection(User $user, Media $media): JsonResponse
    {
        return $this->addFavorite($user, $media);
    }

    public function removeFavorite(User $user, Media $media): JsonResponse
    {
        $this->authorizeCollectionAccess($user);

        if (! $user->collections()->where('media.id', $media->id)->exists()) {
            return response()->json([
                'message' => 'Media belum ditambahkan ke koleksi pengguna ini.',
            ], 404);
        }

        $user->collections()->detach($media->id);

        return response()->json([
            'message' => 'Media berhasil dihapus dari koleksi.',
        ]);
    }

    public function removeFromCollection(User $user, Media $media): JsonResponse
    {
        return $this->removeFavorite($user, $media);
    }

    private function authorizeCollectionAccess(User $user): void
    {
        $authenticatedUser = Auth::user();

        abort_unless(
            $authenticatedUser?->isCreator() || $authenticatedUser?->getAuthIdentifier() === $user->getKey(),
            403,
            'Anda hanya dapat mengakses koleksi milik sendiri.'
        );
    }
}

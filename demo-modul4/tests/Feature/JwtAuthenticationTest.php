<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class JwtAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_registration_creates_a_user_and_issues_a_token(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Pengguna Baru',
            'email' => 'user@example.test',
            'password' => 'secret123',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('user.role', 'user')
            ->assertJsonPath('token_type', 'Bearer');

        $this->assertDatabaseHas('users', [
            'email' => 'user@example.test',
            'role' => 'user',
        ]);

        $this->withToken($response->json('access_token'))
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'user@example.test');
    }

    public function test_creator_registration_requires_admin_token(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Creator Tanpa Admin',
            'email' => 'unauthorized-creator@example.test',
            'password' => 'secret123',
            'role' => 'creator',
        ])->assertForbidden();

        $creator = User::create([
            'name' => 'Creator',
            'email' => 'creator@example.test',
            'password' => 'secret123',
            'role' => 'creator',
        ]);
        $creatorToken = $this->postJson('/api/auth/login', [
            'email' => $creator->email,
            'password' => 'secret123',
        ])->json('access_token');

        Auth::forgetGuards();
        $this->withToken($creatorToken)->postJson('/api/auth/register', [
            'name' => 'Creator Dari Creator',
            'email' => 'creator-from-creator@example.test',
            'password' => 'secret123',
            'role' => 'creator',
        ])->assertForbidden();

        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'password' => 'secret123',
            'role' => 'admin',
        ]);
        $adminToken = $this->postJson('/api/auth/login', [
            'email' => $admin->email,
            'password' => 'secret123',
        ])->assertOk()
            ->assertJsonPath('user.role', 'admin')
            ->json('access_token');

        Auth::forgetGuards();
        $response = $this->withToken($adminToken)->postJson('/api/auth/register', [
            'name' => 'Creator Dibuat Admin',
            'email' => 'admin-created-creator@example.test',
            'password' => 'secret123',
            'role' => 'creator',
        ])
            ->assertCreated()
            ->assertJsonPath('user.role', 'creator');

        $this->assertDatabaseHas('users', [
            'email' => 'admin-created-creator@example.test',
            'role' => 'creator',
        ]);
        $this->withToken($response->json('access_token'))
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.role', 'creator');
    }

    public function test_database_seeder_creates_demo_accounts_with_expected_roles(): void
    {
        $this->seed();

        $this->assertDatabaseHas('users', [
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'role' => 'admin',
        ]);

        $this->assertDatabaseHas('users', [
            'name' => 'User Demo',
            'email' => 'user@example.com',
            'role' => 'user',
        ]);

        $this->assertDatabaseHas('users', [
            'name' => 'Creator Demo',
            'email' => 'creator@example.com',
            'role' => 'creator',
        ]);
    }

    public function test_login_token_is_invalidated_after_logout(): void
    {
        User::create([
            'name' => 'Pengguna Login',
            'email' => 'login@example.test',
            'password' => 'secret123',
            'role' => 'user',
        ]);

        $login = $this->postJson('/api/auth/login', [
            'email' => 'login@example.test',
            'password' => 'secret123',
        ])->assertOk();

        $token = $login->json('access_token');

        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertOk();

        Auth::forgetGuards();
        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertUnauthorized();
    }

    public function test_invalid_credentials_and_missing_tokens_are_rejected(): void
    {
        User::create([
            'name' => 'Pengguna',
            'email' => 'valid@example.test',
            'password' => 'secret123',
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'valid@example.test',
            'password' => 'wrong-password',
        ])->assertUnauthorized();

        $this->getJson('/api/auth/me')->assertUnauthorized();
        $this->withToken('not-a-jwt')->getJson('/api/auth/me')->assertUnauthorized();
        $this->postJson('/api/media', [])->assertUnauthorized();
    }

    public function test_user_can_only_access_their_own_collection(): void
    {
        $owner = User::create([
            'name' => 'Owner',
            'email' => 'owner@example.test',
            'password' => 'secret123',
        ]);
        $otherUser = User::create([
            'name' => 'Other user',
            'email' => 'other@example.test',
            'password' => 'secret123',
        ]);
        $media = Media::create([
            'title' => 'Private collection media',
            'description' => 'Media added to the owner collection.',
            'genre' => 'Drama',
            'episodes' => 12,
            'release_year' => 2025,
            'type' => 'Anime',
        ]);
        $owner->collections()->attach($media->id);

        $ownerToken = $this->postJson('/api/auth/login', [
            'email' => $owner->email,
            'password' => 'secret123',
        ])->json('access_token');

        $this->withToken($ownerToken)
            ->getJson("/api/users/{$owner->id}/collections")
            ->assertOk();

        Auth::forgetGuards();
        $this->withToken($ownerToken)
            ->getJson("/api/users/{$otherUser->id}/collections")
            ->assertForbidden();

        Auth::forgetGuards();
        $this->withToken($ownerToken)
            ->getJson("/api/users/{$otherUser->id}/favorites")
            ->assertForbidden();

        Auth::forgetGuards();
        $this->withToken($ownerToken)
            ->postJson("/api/users/{$otherUser->id}/collections/{$media->id}")
            ->assertForbidden();

        Auth::forgetGuards();
        $this->withToken($ownerToken)
            ->deleteJson("/api/users/{$otherUser->id}/collections/{$media->id}")
            ->assertForbidden();
    }

    public function test_public_media_endpoints_do_not_reveal_user_collections(): void
    {
        $owner = User::create([
            'name' => 'Collection owner',
            'email' => 'collection-owner@example.test',
            'password' => 'secret123',
        ]);
        $media = Media::create([
            'title' => 'Media with private collection',
            'description' => 'Collection membership must remain private.',
            'genre' => 'Drama',
            'episodes' => 12,
            'release_year' => 2025,
            'type' => 'Anime',
        ]);
        $owner->collections()->attach($media->id);

        $this->getJson('/api/media')
            ->assertOk()
            ->assertJsonPath('data.0.collected_by', []);

        $this->getJson("/api/media/{$media->id}")
            ->assertOk()
            ->assertJsonPath('data.collected_by', []);
    }

    public function test_only_admin_can_create_creator_accounts_and_default_role_remains_user(): void
    {
        $creator = User::create([
            'name' => 'Creator',
            'email' => 'creator@example.test',
            'password' => 'secret123',
            'role' => 'creator',
        ]);
        $token = $this->postJson('/api/auth/login', [
            'email' => $creator->email,
            'password' => 'secret123',
        ])->json('access_token');

        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/users', [
            'name' => 'Managed creator',
            'email' => 'managed-creator@example.test',
            'password' => 'secret123',
            'role' => 'creator',
        ])
            ->assertForbidden();

        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/users', [
            'name' => 'Managed user',
            'email' => 'managed-user@example.test',
            'password' => 'secret123',
        ])
            ->assertCreated()
            ->assertJsonPath('data.role', 'user');

        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/users', [
            'name' => 'Invalid role user',
            'email' => 'invalid-role@example.test',
            'password' => 'secret123',
            'role' => 'admin',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['role']);

        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'password' => 'secret123',
            'role' => 'admin',
        ]);
        $adminToken = $this->postJson('/api/auth/login', [
            'email' => $admin->email,
            'password' => 'secret123',
        ])->assertOk()
            ->assertJsonPath('user.role', 'admin')
            ->json('access_token');

        Auth::forgetGuards();
        $creatorResponse = $this->withToken($adminToken)->postJson('/api/users', [
            'name' => 'Admin-created creator',
            'email' => 'admin-created-creator@example.test',
            'password' => 'secret123',
            'role' => 'creator',
        ])
            ->assertCreated()
            ->assertJsonPath('data.role', 'creator');

        $this->assertNotEmpty($creatorResponse->json('access_token'));
        Auth::forgetGuards();
        $this->withToken($creatorResponse->json('access_token'))
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.role', 'creator');
    }

    public function test_api_validation_errors_are_json_without_accept_header(): void
    {
        $this->post('/api/auth/register', [
            'name' => 'Postman Creator',
            'email' => 'postman@example.test',
            'password' => 'short',
        ])
            ->assertUnprocessable()
            ->assertHeader('content-type', 'application/json')
            ->assertJsonValidationErrors(['password']);
    }

    public function test_user_cannot_manage_media_but_creator_can_upload_public_image(): void
    {
        Storage::fake('public');

        $userToken = $this->postJson('/api/auth/register', [
            'name' => 'Pengguna',
            'email' => 'user@example.test',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->json('access_token');

        $this->withToken($userToken)
            ->postJson('/api/media', [])
            ->assertForbidden();

        Auth::forgetGuards();
        $this->withToken($userToken)
            ->postJson('/api/users', [
                'name' => 'Unauthorized creator',
                'email' => 'unauthorized-creator@example.test',
                'password' => 'secret123',
                'role' => 'creator',
            ])
            ->assertForbidden();

        $user = User::where('email', 'user@example.test')->firstOrFail();
        $media = Media::create([
            'title' => 'Media koleksi user',
            'description' => 'Media publik yang dapat disimpan user.',
            'genre' => 'Drama',
            'episodes' => 12,
            'release_year' => 2025,
            'type' => 'Anime',
        ]);

        $this->withToken($userToken)
            ->postJson("/api/users/{$user->id}/collections/{$media->id}")
            ->assertOk();

        $this->withToken($userToken)
            ->deleteJson("/api/users/{$user->id}/collections/{$media->id}")
            ->assertOk();

        $creator = User::create([
            'name' => 'Creator',
            'email' => 'creator@example.test',
            'password' => 'secret123',
            'role' => 'creator',
        ]);

        $creatorToken = $this->postJson('/api/auth/login', [
            'email' => $creator->email,
            'password' => 'secret123',
        ])->json('access_token');

        Auth::forgetGuards();
        $response = $this->withToken($creatorToken)->post('/api/media', [
            'title' => 'Media dengan gambar',
            'description' => 'Deskripsi media',
            'genre' => 'Drama',
            'episodes' => 12,
            'release_year' => 2025,
            'type' => 'Anime',
            'image' => UploadedFile::fake()->image('cover.jpg'),
        ], ['Accept' => 'application/json']);

        $response
            ->assertCreated()
            ->assertJsonPath('data.image_url', fn ($url) => str_contains($url, '/storage/media/'));

        $media = Media::findOrFail($response->json('data.id'));
        $this->assertTrue(Storage::disk('public')->exists($media->image_path));
    }

    public function test_media_image_must_be_an_allowed_image_file(): void
    {
        $creator = User::create([
            'name' => 'Creator',
            'email' => 'creator@example.test',
            'password' => 'secret123',
            'role' => 'creator',
        ]);

        $token = $this->postJson('/api/auth/login', [
            'email' => $creator->email,
            'password' => 'secret123',
        ])->json('access_token');

        $this->withToken($token)->post('/api/media', [
            'title' => 'Media invalid',
            'description' => 'Deskripsi media',
            'genre' => 'Drama',
            'episodes' => 12,
            'release_year' => 2025,
            'type' => 'Anime',
            'image' => UploadedFile::fake()->create('cover.txt', 10, 'text/plain'),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image']);
    }

    public function test_creator_can_update_media_image_with_multipart_method_override(): void
    {
        Storage::fake('public');

        $creator = User::create([
            'name' => 'Creator',
            'email' => 'image-update-creator@example.test',
            'password' => 'secret123',
            'role' => 'creator',
        ]);
        $token = $this->postJson('/api/auth/login', [
            'email' => $creator->email,
            'password' => 'secret123',
        ])->json('access_token');
        $media = Media::create([
            'title' => 'Media sebelum update',
            'description' => 'Deskripsi media',
            'genre' => 'Drama',
            'episodes' => 12,
            'release_year' => 2025,
            'type' => 'Anime',
        ]);

        $response = $this->withToken($token)->post("/api/media/{$media->id}", [
            '_method' => 'PATCH',
            'title' => 'Media setelah update',
            'image' => UploadedFile::fake()->image('cover-update.jpg'),
        ], ['Accept' => 'application/json']);

        $response
            ->assertOk()
            ->assertJsonPath('data.title', 'Media setelah update')
            ->assertJsonPath('data.image_url', fn ($url) => str_contains($url, '/storage/media/'));

        $media->refresh();
        $this->assertTrue(Storage::disk('public')->exists($media->image_path));
    }

    public function test_media_image_cannot_exceed_two_megabytes(): void
    {
        Storage::fake('public');

        $creator = User::create([
            'name' => 'Creator',
            'email' => 'creator@example.test',
            'password' => 'secret123',
            'role' => 'creator',
        ]);
        $token = $this->postJson('/api/auth/login', [
            'email' => $creator->email,
            'password' => 'secret123',
        ])->json('access_token');

        $this->withToken($token)->post('/api/media', [
            'title' => 'Media gambar terlalu besar',
            'description' => 'Deskripsi media',
            'genre' => 'Drama',
            'episodes' => 12,
            'release_year' => 2025,
            'type' => 'Anime',
            'image' => UploadedFile::fake()->image('oversized.jpg')->size(2049),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image']);
    }
}

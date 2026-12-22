<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpdateResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $creator = User::create([
            'name' => 'Creator Test',
            'email' => 'creator@example.test',
            'password' => 'password123',
            'role' => 'creator',
        ]);

        $this->actingAs($creator, 'api');
    }

    public function test_media_json_is_parsed_when_content_type_header_is_missing(): void
    {
        $payload = json_encode([
            'title' => 'Media Tanpa Header',
            'description' => 'Deskripsi media',
            'genre' => 'Action',
            'episodes' => 20,
            'release_year' => 2023,
            'type' => 'Anime',
        ], JSON_THROW_ON_ERROR);

        $response = $this->call(
            'POST',
            '/api/media',
            [],
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
            $payload,
        );

        $response
            ->assertCreated()
            ->assertJsonPath('data.title', 'Media Tanpa Header');
    }

    public function test_valid_media_can_be_created(): void
    {
        $response = $this->postJson('/api/media', [
            'title' => 'Naruto',
            'description' => 'Perjalanan ninja untuk menjadi Hokage.',
            'genre' => 'Action, Adventure',
            'episodes' => 220,
            'release_year' => 2002,
            'type' => 'Anime',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.title', 'Naruto')
            ->assertJsonPath('data.episodes', 220);

        $this->assertDatabaseHas('media', [
            'title' => 'Naruto',
            'episodes' => 220,
        ]);
    }

    public function test_media_with_empty_title_returns_validation_error(): void
    {
        $response = $this->postJson('/api/media', [
            'title' => '',
            'description' => 'Deskripsi media',
            'genre' => 'Action',
            'episodes' => 12,
            'release_year' => 2024,
            'type' => 'Anime',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title']);
    }

    public function test_media_title_cannot_be_empty_when_updated(): void
    {
        $media = Media::create([
            'title' => 'Judul Lama',
            'description' => 'Deskripsi Lama',
            'genre' => 'Action',
            'episodes' => 12,
            'release_year' => 2024,
            'type' => 'Anime',
        ]);

        $response = $this->patchJson("/api/media/{$media->id}", [
            'title' => '',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title'])
            ->assertJsonPath('errors.title.0', 'Judul media wajib diisi.');
    }

    public function test_user_email_cannot_be_empty_when_created(): void
    {
        $response = $this->postJson('/api/users', [
            'name' => 'Pengguna Baru',
            'email' => '',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email'])
            ->assertJsonPath('errors.email.0', 'Email wajib diisi.');
    }

    public function test_media_type_cannot_be_empty_when_created(): void
    {
        $response = $this->postJson('/api/media', [
            'title' => 'Media Baru',
            'description' => 'Deskripsi media',
            'genre' => 'Action',
            'episodes' => 12,
            'release_year' => 2024,
            'type' => '',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type'])
            ->assertJsonPath('errors.type.0', 'Tipe media wajib diisi.');
    }

    public function test_required_fields_for_new_media_return_validation_messages(): void
    {
        $response = $this->postJson('/api/media', []);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'title',
                'description',
                'genre',
                'episodes',
                'release_year',
                'type',
            ])
            ->assertJsonPath('errors.title.0', 'Judul media wajib diisi.')
            ->assertJsonPath('errors.description.0', 'Deskripsi media wajib diisi.')
            ->assertJsonPath('errors.genre.0', 'Genre media wajib diisi.')
            ->assertJsonPath('errors.episodes.0', 'Jumlah episode wajib diisi.')
            ->assertJsonPath('errors.release_year.0', 'Tahun rilis wajib diisi.')
            ->assertJsonPath('errors.type.0', 'Tipe media wajib diisi.');
    }

    public function test_required_fields_for_new_user_return_validation_messages(): void
    {
        $response = $this->postJson('/api/users', []);

        $response
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Validasi data user gagal.')
            ->assertJsonValidationErrors(['name', 'email'])
            ->assertJsonPath('errors.name.0', 'Nama wajib diisi.')
            ->assertJsonPath('errors.email.0', 'Email wajib diisi.');
    }

    public function test_required_fields_for_updated_user_return_validation_messages(): void
    {
        $user = User::factory()->create();

        $response = $this->patchJson("/api/users/{$user->id}", [
            'name' => '',
            'email' => '',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Validasi data user gagal.')
            ->assertJsonValidationErrors(['name', 'email'])
            ->assertJsonPath('errors.name.0', 'Nama wajib diisi.')
            ->assertJsonPath('errors.email.0', 'Email wajib diisi.');
    }

    public function test_required_fields_for_updated_media_return_validation_messages(): void
    {
        $media = Media::create([
            'title' => 'Judul Lama',
            'description' => 'Deskripsi Lama',
            'genre' => 'Action',
            'episodes' => 12,
            'release_year' => 2024,
            'type' => 'Anime',
        ]);

        $response = $this->patchJson("/api/media/{$media->id}", [
            'title' => '',
            'description' => '',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Validasi data media gagal.')
            ->assertJsonValidationErrors(['title', 'description'])
            ->assertJsonPath('errors.title.0', 'Judul media wajib diisi.')
            ->assertJsonPath('errors.description.0', 'Deskripsi media wajib diisi.');
    }

    public function test_missing_media_returns_not_found(): void
    {
        $response = $this->getJson('/api/media/999999');

        $response
            ->assertNotFound()
            ->assertJsonPath('message', 'Media tidak ditemukan.');
    }

    public function test_missing_user_returns_not_found(): void
    {
        $response = $this->getJson('/api/users/999999');

        $response
            ->assertNotFound()
            ->assertJsonPath('message', 'User tidak ditemukan.');
    }

    public function test_removing_media_that_was_not_added_returns_error(): void
    {
        $user = User::factory()->create();
        $media = Media::create([
            'title' => 'Media Belum Ditambahkan',
            'description' => 'Deskripsi',
            'genre' => 'Drama',
            'episodes' => 12,
            'release_year' => 2024,
            'type' => 'Anime',
        ]);

        $response = $this->deleteJson("/api/users/{$user->id}/collections/{$media->id}");

        $response
            ->assertNotFound()
            ->assertJsonPath('message', 'Media belum ditambahkan ke koleksi pengguna ini.');
    }

    public function test_adding_the_same_media_twice_returns_error(): void
    {
        $user = User::factory()->create();
        $media = Media::create([
            'title' => 'Media Duplikat',
            'description' => 'Deskripsi',
            'genre' => 'Drama',
            'episodes' => 12,
            'release_year' => 2024,
            'type' => 'Anime',
        ]);

        $this->postJson("/api/users/{$user->id}/collections/{$media->id}")
            ->assertOk();

        $response = $this->postJson("/api/users/{$user->id}/collections/{$media->id}");

        $response
            ->assertConflict()
            ->assertJsonPath('message', 'Media sudah ditambahkan ke koleksi pengguna ini.');
    }

    public function test_duplicate_user_email_returns_validation_error(): void
    {
        User::factory()->create([
            'name' => 'Pengguna Lama',
            'email' => 'duplikat@example.com',
        ]);

        $response = $this->postJson('/api/users', [
            'name' => 'Pengguna Baru',
            'email' => 'duplikat@example.com',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_user_can_be_updated_with_put(): void
    {
        $user = User::factory()->create([
            'name' => 'Nama Lama',
            'email' => 'lama@example.com',
        ]);

        $response = $this->putJson("/api/users/{$user->id}", [
            'name' => 'Nama Baru',
            'email' => 'baru@example.com',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('data.name', 'Nama Baru')
            ->assertJsonPath('data.email', 'baru@example.com');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Nama Baru',
            'email' => 'baru@example.com',
        ]);
    }

    public function test_media_can_be_updated_with_put(): void
    {
        $media = Media::create([
            'title' => 'Judul Lama',
            'description' => 'Deskripsi Lama',
            'genre' => 'Action',
            'episodes' => 12,
            'release_year' => 2024,
            'type' => 'Anime',
        ]);

        $response = $this->putJson("/api/media/{$media->id}", [
            'title' => 'Judul Baru',
            'description' => 'Deskripsi Baru',
            'genre' => 'Drama',
            'episodes' => 24,
            'release_year' => 2025,
            'type' => 'Movie',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('data.title', 'Judul Baru')
            ->assertJsonPath('data.description', 'Deskripsi Baru')
            ->assertJsonPath('data.genre', 'Drama')
            ->assertJsonPath('data.episodes', 24)
            ->assertJsonPath('data.release_year', 2025);

        $this->assertDatabaseHas('media', [
            'id' => $media->id,
            'title' => 'Judul Baru',
            'description' => 'Deskripsi Baru',
            'genre' => 'Drama',
            'episodes' => 24,
            'release_year' => 2025,
            'type' => 'Movie',
        ]);
    }
}

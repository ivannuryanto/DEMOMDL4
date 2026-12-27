<?php

namespace Database\Seeders;

use App\Models\Media;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class MediaSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach ([
            'frieren-cover.jpg' => 'media/frieren-cover.jpg',
            'one-piece-cover.jpg' => 'media/one-piece-cover.jpg',
            'haikyuu-cover.jpg' => 'media/haikyuu-cover.jpg',
        ] as $assetName => $storagePath) {
            $coverSource = database_path("seeders/assets/{$assetName}");

            if (! is_file($coverSource)) {
                throw new \RuntimeException("Sampul {$assetName} tidak ditemukan di database/seeders/assets.");
            }

            $coverContents = file_get_contents($coverSource);

            if ($coverContents === false || ! Storage::disk('public')->put($storagePath, $coverContents)) {
                throw new \RuntimeException("Gagal menyimpan sampul {$assetName} ke public storage.");
            }
        }

        $media = [
            [
                'title' => 'Frieren: Beyond Journey’s End',
                'image_path' => 'media/frieren-cover.jpg',
                'description' => 'Perjalanan elf penyihir memahami arti hubungan setelah petualangan berakhir.',
                'genre' => 'Adventure, Drama',
                'episodes' => 28,
                'release_year' => 2023,
                'type' => 'Anime',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'title' => 'One Piece',
                'image_path' => 'media/one-piece-cover.jpg',
                'description' => 'Petualangan kru Topi Jerami dalam mencari harta karun legendaris.',
                'genre' => 'Action, Adventure',
                'episodes' => 1122,
                'release_year' => 1999,
                'type' => 'Anime',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'title' => 'Haikyuu!!',
                'image_path' => 'media/haikyuu-cover.jpg',
                'description' => 'Perjuangan tim voli SMA untuk mencapai pertandingan nasional.',
                'genre' => 'Sports, Comedy',
                'episodes' => 85,
                'release_year' => 2014,
                'type' => 'Anime',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ];

        foreach ($media as $item) {
            Media::query()->updateOrCreate(
                ['title' => $item['title']],
                $item
            );
        }
    }
}

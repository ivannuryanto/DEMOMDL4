<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMediaRequest;
use App\Http\Requests\UpdateMediaRequest;
use App\Http\Resources\MediaResource;
use App\Models\Media;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class MediaController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $media = Media::query()
            ->when($request->filled('search'), function ($query) use ($request) {
                $query->where('title', 'like', '%' . trim((string) $request->query('search')) . '%');
            })
            ->orderBy('id')
            ->get();

        return MediaResource::collection($media);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreMediaRequest $request): JsonResponse
    {
        $data = $request->validated();
        unset($data['image']);
        $imagePath = $this->storeImage($request->file('image'));

        try {
            $media = Media::create([
                ...$data,
                'image_path' => $imagePath,
            ]);
        } catch (Throwable $exception) {
            $this->deleteImage($imagePath);
            throw $exception;
        }

        return (new MediaResource($media))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Media $media): MediaResource
    {
        return new MediaResource($media);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateMediaRequest $request, Media $media): MediaResource
    {
        $data = $request->validated();
        unset($data['image']);

        if ($request->hasFile('image')) {
            $newImagePath = $this->storeImage($request->file('image'));
            $oldImagePath = $media->image_path;

            try {
                $media->update([
                    ...$data,
                    'image_path' => $newImagePath,
                ]);
            } catch (Throwable $exception) {
                $this->deleteImage($newImagePath);
                throw $exception;
            }

            $this->deleteImage($oldImagePath);
        } else {
            $media->update($data);
        }

        return new MediaResource($media);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Media $media): JsonResponse
    {
        $imagePath = $media->image_path;
        $media->delete();
        $this->deleteImage($imagePath);

        return response()->json([
            'message' => 'Media berhasil dihapus.',
        ]);
    }

    private function storeImage(?UploadedFile $image): ?string
    {
        if (! $image) {
            return null;
        }

        $path = $image->store('media', 'public');

        if ($path === false) {
            throw new RuntimeException('Gambar gagal disimpan pada public disk.');
        }

        return $path;
    }

    private function deleteImage(?string $path): void
    {
        if ($path !== null) {
            Storage::disk('public')->delete($path);
        }
    }
}

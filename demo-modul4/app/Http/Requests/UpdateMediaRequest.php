<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class UpdateMediaRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:255', Rule::unique('media', 'title')->ignore($this->route('media'))],
            'description' => ['sometimes', 'required', 'string'],
            'genre' => ['sometimes', 'required', 'string', 'max:255'],
            'episodes' => ['sometimes', 'required', 'integer', 'min:1'],
            'release_year' => ['sometimes', 'required', 'integer', 'min:1888', 'max:2100'],
            'type' => ['sometimes', 'string', 'max:255'],
            'image' => ['sometimes', 'nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Judul media wajib diisi.',
            'title.string' => 'Judul media harus berupa teks.',
            'title.max' => 'Judul media maksimal 255 karakter.',
            'title.unique' => 'Judul media sudah digunakan.',
            'description.required' => 'Deskripsi media wajib diisi.',
            'description.string' => 'Deskripsi media harus berupa teks.',
            'genre.required' => 'Genre media wajib diisi.',
            'genre.string' => 'Genre media harus berupa teks.',
            'genre.max' => 'Genre media maksimal 255 karakter.',
            'episodes.required' => 'Jumlah episode wajib diisi.',
            'episodes.integer' => 'Jumlah episode harus berupa angka.',
            'episodes.min' => 'Jumlah episode minimal 1.',
            'release_year.required' => 'Tahun rilis wajib diisi.',
            'release_year.integer' => 'Tahun rilis harus berupa angka.',
            'release_year.min' => 'Tahun rilis minimal 1888.',
            'release_year.max' => 'Tahun rilis maksimal 2100.',
            'type.string' => 'Tipe media harus berupa teks.',
            'type.max' => 'Tipe media maksimal 255 karakter.',
            'image.file' => 'File gambar tidak valid.',
            'image.image' => 'File yang diunggah harus berupa gambar.',
            'image.mimes' => 'Format gambar harus JPG, JPEG, PNG, atau WEBP.',
            'image.max' => 'Ukuran gambar maksimal 2 MB.',
        ];
    }

    protected function failedValidation(Validator $validator): never
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Validasi data media gagal.',
            'errors' => $validator->errors(),
        ], 422));
    }
}

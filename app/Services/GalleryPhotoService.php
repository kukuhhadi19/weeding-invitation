<?php

namespace App\Services;

use App\Models\GalleryPhoto;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class GalleryPhotoService
{
    public const MAX_RAW_KB = 5120; // 5 MB

    public const MAX_OPTIMIZED_BYTES = 1048576; // 1 MB

    public const MAX_DIMENSION = 1920;

    public const ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    public function __construct(
        protected SubscriptionLimitService $limitService,
    ) {}

    /**
     * Summarize the user's gallery quota usage for the current invitation.
     *
     * @return array{used: int, limit: int, remaining: int, is_unlimited: bool, limit_reached: bool, tier_name: string}
     */
    public function quotaSummary(User $user, Invitation $invitation): array
    {
        $tier = $this->limitService->resolveTier($user);
        $used = (int) $invitation->galleryPhotos()->count();
        $limit = (int) $tier->max_gallery_photos;
        $isUnlimited = $limit === -1;

        return [
            'used' => $used,
            'limit' => $limit,
            'remaining' => $isUnlimited ? -1 : max(0, $limit - $used),
            'is_unlimited' => $isUnlimited,
            'limit_reached' => ! $isUnlimited && $used >= $limit,
            'tier_name' => $tier->name,
        ];
    }

    /**
     * Validate, compress to WebP (<= 1MB), store, and record uploaded gallery photos.
     *
     * @param  array<int, UploadedFile>  $files
     * @return Collection<int, GalleryPhoto>
     *
     * @throws ValidationException
     */
    public function uploadPhotos(User $user, Invitation $invitation, array $files): Collection
    {
        $fileList = array_values(array_filter($files));

        if ($fileList === []) {
            return new Collection;
        }

        $validator = Validator::make(['photoUploads' => $fileList], [
            'photoUploads' => ['required', 'array', 'min:1'],
            'photoUploads.*' => [
                'required',
                'file',
                'mimetypes:image/jpeg,image/png,image/webp',
                'mimes:jpg,jpeg,png,webp',
                'max:'.self::MAX_RAW_KB,
            ],
        ], [
            'photoUploads.*.file' => 'File yang diunggah harus berupa gambar valid.',
            'photoUploads.*.mimetypes' => 'Format foto hanya mendukung JPEG, PNG, atau WebP.',
            'photoUploads.*.mimes' => 'Ekstensi file foto harus .jpg, .jpeg, .png, atau .webp.',
            'photoUploads.*.max' => 'Ukuran maksimal tiap file mentah adalah 5 MB.',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $quota = $this->quotaSummary($user, $invitation);
        if (! $quota['is_unlimited'] && ($quota['used'] + count($fileList)) > $quota['limit']) {
            $remaining = $quota['remaining'];
            $message = $remaining === 0
                ? "Kuota galeri foto untuk paket {$quota['tier_name']} ({$quota['limit']} foto) sudah penuh. Hapus foto yang ada atau upgrade paket langganan Anda."
                : "Jumlah foto melebihi sisa kuota paket {$quota['tier_name']} (tersisa {$remaining} dari {$quota['limit']} slot foto).";

            throw ValidationException::withMessages([
                'photoUploads' => [$message],
            ]);
        }

        $storedPaths = [];

        try {
            foreach ($fileList as $uploadedFile) {
                $webpBinary = $this->optimizeUploadedImageToWebp($uploadedFile);
                $storagePath = "invitations/{$invitation->id}/gallery/".Str::uuid().'.webp';

                Storage::disk('public')->put($storagePath, $webpBinary);
                $storedPaths[] = $storagePath;
            }

            return DB::transaction(function () use ($invitation, $storedPaths): Collection {
                $nextOrder = ((int) $invitation->galleryPhotos()->max('sort_order')) + 1;
                if ($invitation->galleryPhotos()->count() === 0) {
                    $nextOrder = 0;
                }

                $created = new Collection;

                foreach ($storedPaths as $offset => $path) {
                    $created->push(
                        $invitation->galleryPhotos()->create([
                            'photo_path' => $path,
                            'caption' => null,
                            'sort_order' => $nextOrder + $offset,
                        ])
                    );
                }

                $invitation->forceFill(['last_autosaved_at' => now()])->save();

                return $created;
            });
        } catch (Throwable $exception) {
            foreach ($storedPaths as $path) {
                Storage::disk('public')->delete($path);
            }

            if ($exception instanceof ValidationException) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'photoUploads' => ['Gagal memproses gambar ke WebP: '.$exception->getMessage()],
            ]);
        }
    }

    /**
     * Reorder photos belonging to the invitation using an ordered array of photo IDs.
     *
     * @param  array<int, int|string>  $orderedIds
     */
    public function reorderPhotos(Invitation $invitation, array $orderedIds): void
    {
        $validIds = $invitation->galleryPhotos()
            ->ordered()
            ->pluck('id')
            ->all();

        $normalizedInput = array_values(array_unique(array_map('intval', $orderedIds)));
        $filtered = array_values(array_intersect($normalizedInput, $validIds));
        $missing = array_values(array_diff($validIds, $filtered));
        $finalSequence = array_merge($filtered, $missing);

        DB::transaction(function () use ($invitation, $finalSequence): void {
            foreach ($finalSequence as $position => $photoId) {
                $invitation->galleryPhotos()
                    ->where('id', $photoId)
                    ->update(['sort_order' => $position]);
            }

            $invitation->forceFill(['last_autosaved_at' => now()])->save();
        });
    }

    /**
     * Update optional photo caption in Bahasa Indonesia validation bounds.
     *
     * @throws ValidationException
     */
    public function updateCaption(GalleryPhoto $photo, ?string $caption): GalleryPhoto
    {
        $cleaned = trim((string) $caption);

        $validator = Validator::make(['caption' => $cleaned === '' ? null : $cleaned], [
            'caption' => ['nullable', 'string', 'max:255'],
        ], [
            'caption.max' => 'Keterangan foto maksimal 255 karakter.',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $photo->forceFill([
            'caption' => $cleaned === '' ? null : $cleaned,
        ])->save();

        $photo->invitation()->update(['last_autosaved_at' => now()]);

        return $photo->refresh();
    }

    /**
     * Delete a gallery photo (file storage cleanup occurs via model hook) and resequence order.
     */
    public function deletePhoto(GalleryPhoto $photo): void
    {
        $invitation = $photo->invitation;

        DB::transaction(function () use ($photo, $invitation): void {
            $photo->delete();

            if ($invitation) {
                $remainingIds = $invitation->galleryPhotos()->ordered()->pluck('id')->all();
                foreach ($remainingIds as $index => $remainingId) {
                    $invitation->galleryPhotos()->where('id', $remainingId)->update(['sort_order' => $index]);
                }

                $invitation->forceFill(['last_autosaved_at' => now()])->save();
            }
        });
    }

    /**
     * Convert an uploaded JPEG/PNG/WebP file into an optimized WebP binary <= 1MB.
     */
    public function optimizeUploadedImageToWebp(UploadedFile $file): string
    {
        $realPath = $file->getRealPath();
        if ($realPath === false || ! is_file($realPath)) {
            throw new RuntimeException('File upload sementara tidak ditemukan.');
        }

        $imageInfo = @getimagesize($realPath);
        if ($imageInfo === false || ! isset($imageInfo[2])) {
            throw new RuntimeException('Isi file bukan gambar yang valid.');
        }

        $imageType = $imageInfo[2];
        if (! in_array($imageType, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new RuntimeException('Tipe gambar tidak didukung untuk konversi WebP.');
        }

        if (function_exists('imagewebp')) {
            return $this->compressWithGd($realPath, $imageType);
        }

        if (extension_loaded('imagick')) {
            return $this->compressWithImagick($realPath);
        }

        throw new RuntimeException('Ekstensi GD atau Imagick WebP belum aktif di server.');
    }

    private function compressWithGd(string $path, int $imageType): string
    {
        $source = match ($imageType) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            default => false,
        };

        if ($source === false) {
            throw new RuntimeException('Gagal membaca data gambar dengan GD.');
        }

        $working = $this->applyExifOrientationIfJpeg($source, $path, $imageType);
        $working = $this->ensureTrueColorAlpha($working);
        $working = $this->resizeWithinBounds($working, self::MAX_DIMENSION);

        try {
            $scales = [1.0, 0.78, 0.6];
            $qualities = [82, 70, 56, 42, 30];

            foreach ($scales as $scaleFactor) {
                $candidate = $scaleFactor < 1.0
                    ? $this->resizeByFactor($working, $scaleFactor)
                    : $working;

                try {
                    foreach ($qualities as $quality) {
                        $binary = $this->encodeGdWebp($candidate, $quality);
                        if (strlen($binary) <= self::MAX_OPTIMIZED_BYTES) {
                            return $binary;
                        }
                    }

                    // Keep the smallest fallback on last pass if an image stays extremely dense.
                    if ($scaleFactor === 0.6) {
                        return $this->encodeGdWebp($candidate, 24);
                    }
                } finally {
                    if ($candidate !== $working) {
                        imagedestroy($candidate);
                    }
                }
            }
        } finally {
            imagedestroy($working);
        }

        throw new RuntimeException('Gagal mengompres gambar ke format WebP.');
    }

    private function encodeGdWebp(\GdImage $image, int $quality): string
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'webp_');
        if ($tmpPath === false) {
            throw new RuntimeException('Gagal membuat file sementara untuk WebP.');
        }

        try {
            if (! imagewebp($image, $tmpPath, $quality)) {
                throw new RuntimeException('GD imagewebp gagal menulis output.');
            }

            $bytes = file_get_contents($tmpPath);
            if ($bytes === false) {
                throw new RuntimeException('Gagal membaca hasil kompresi WebP.');
            }

            return $bytes;
        } finally {
            @unlink($tmpPath);
        }
    }

    private function applyExifOrientationIfJpeg(\GdImage $image, string $path, int $imageType): \GdImage
    {
        if ($imageType !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => null,
        };

        if ($rotated instanceof \GdImage) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }

    private function ensureTrueColorAlpha(\GdImage $image): \GdImage
    {
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);

        return $image;
    }

    private function resizeWithinBounds(\GdImage $image, int $maxEdge): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $longest = max($width, $height);

        if ($longest <= $maxEdge || $width <= 0 || $height <= 0) {
            return $image;
        }

        $ratio = $maxEdge / $longest;

        return $this->resizeByFactor($image, $ratio, destroySource: true);
    }

    private function resizeByFactor(\GdImage $image, float $factor, bool $destroySource = false): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $targetWidth = max(1, (int) round($width * $factor));
        $targetHeight = max(1, (int) round($height * $factor));

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        if ($canvas === false) {
            return $image;
        }

        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefill($canvas, 0, 0, $transparent);

        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        if ($destroySource) {
            imagedestroy($image);
        }

        return $canvas;
    }

    private function compressWithImagick(string $path): string
    {
        $imagickClass = 'Imagick';
        $imagick = new $imagickClass($path);
        $imagick->autoOrient();

        $width = $imagick->getImageWidth();
        $height = $imagick->getImageHeight();
        if (max($width, $height) > self::MAX_DIMENSION) {
            $imagick->resizeImage(self::MAX_DIMENSION, self::MAX_DIMENSION, \Imagick::FILTER_LANCZOS, 1, true);
        }

        $imagick->setImageFormat('webp');

        foreach ([82, 70, 56, 42, 30] as $quality) {
            $imagick->setImageCompressionQuality($quality);
            $blob = $imagick->getImagesBlob();
            if (strlen($blob) <= self::MAX_OPTIMIZED_BYTES) {
                $imagick->clear();

                return $blob;
            }
        }

        $blob = $imagick->getImagesBlob();
        $imagick->clear();

        return $blob;
    }
}

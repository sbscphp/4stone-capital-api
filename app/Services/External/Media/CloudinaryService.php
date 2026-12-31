<?php

namespace App\Services\External\Media;

use App\Exceptions\ApiException;
use App\Services\External\Media\Data\UploadedMediaData;
use Carbon\CarbonInterface;
use Cloudinary\Api\Exception\ApiError;
use CodebarAg\FlysystemCloudinary\FlysystemCloudinaryAdapter;
use finfo;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Mime\MimeTypes;
use Throwable;

/**
 * Stores media on Cloudinary through the `cloudinary` filesystem disk
 * (codebar-ag/laravel-flysystem-cloudinary), so credentials and the root folder live in
 * config/filesystems.php with every other disk.
 *
 * Validate type and size in the FormRequest before calling this. Store `retrieval_id` on the model
 * and resolve URLs from it; KYC documents should go in their own directory (e.g. `kyc/{uuid}`).
 *
 * Resource type matters: image/video public ids carry no extension (Cloudinary appends the format
 * to the URL), raw files (PDF, CSV) keep theirs. The type is decided here from the sniffed MIME and
 * sent explicitly, so the stored id always matches what url() and delete() address.
 */
class CloudinaryService
{
    public const DISK = 'cloudinary';

    /**
     * Cloudinary delivery type of private files. Unlike `private`, it also protects resized copies.
     */
    private const PRIVATE_TYPE = 'authenticated';

    /**
     * @param  UploadedFile|string  $file  an upload, or a base64 string (optionally a `data:` URI)
     */
    public function upload(UploadedFile|string $file, string $directory = ''): UploadedMediaData
    {
        return is_string($file) ? $this->uploadBase64($file, $directory) : $this->uploadFile($file, $directory);
    }

    /**
     * Store a file that can only be opened through temporaryUrl(). Its name is not used in the
     * stored path, because names of personal documents often hold personal data.
     */
    public function uploadPrivate(UploadedFile $file, string $directory): UploadedMediaData
    {
        return $this->uploadFile($file, $directory, isPrivate: true);
    }

    /**
     * A link to a private file that works until `$expiresAt`. Made locally, without calling Cloudinary.
     */
    public function temporaryUrl(string $retrievalId, string $mimeType, CarbonInterface $expiresAt): string
    {
        $adapter = $this->disk()->getAdapter();

        if (! $adapter instanceof FlysystemCloudinaryAdapter) {
            return $this->disk()->temporaryUrl($retrievalId, $expiresAt);
        }

        $resourceType = $this->resourceType($mimeType);

        // Raw files carry their extension in the id; images need it as the format.
        $format = $resourceType === 'raw' ? '' : (new MimeTypes)->getExtensions($mimeType)[0];

        return $adapter->cloudinary->uploadApi()->privateDownloadUrl($this->publicId($retrievalId), $format, [
            'type' => self::PRIVATE_TYPE,
            'resource_type' => $resourceType,
            'expires_at' => $expiresAt->getTimestamp(),
        ]);
    }

    /**
     * Delete a private file. The disk's own delete() only finds public ones.
     */
    public function deletePrivate(string $retrievalId, string $mimeType): bool
    {
        $adapter = $this->disk()->getAdapter();

        if (! $adapter instanceof FlysystemCloudinaryAdapter) {
            return $this->delete($retrievalId);
        }

        try {
            $response = $adapter->cloudinary->uploadApi()->destroy($this->publicId($retrievalId), [
                'type' => self::PRIVATE_TYPE,
                'resource_type' => $this->resourceType($mimeType),
                'invalidate' => true,
            ]);
        } catch (ApiError $exception) {
            throw new ApiException('The media service is unavailable. Please try again.', 502, $exception);
        }

        return ($response['result'] ?? null) === 'ok';
    }

    /**
     * Delete by retrieval id. Returns false when the asset was already gone.
     */
    public function delete(string $retrievalId): bool
    {
        return $this->attempt(fn (): bool => $this->disk()->delete($retrievalId));
    }

    /**
     * The URL Cloudinary actually serves. Looked up through the API because the adapter's plain
     * URL builder always emits `/image/upload/`, which 404s for raw files.
     */
    public function url(string $retrievalId): string
    {
        $adapter = $this->disk()->getAdapter();
        $url = $adapter instanceof FlysystemCloudinaryAdapter ? $adapter->getUrlViaRequest($retrievalId) : null;

        return is_string($url) && $url !== '' ? $url : $this->disk()->url($retrievalId);
    }

    private function uploadFile(UploadedFile $file, string $directory, bool $isPrivate = false): UploadedMediaData
    {
        $title = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $mimeType = $file->getMimeType() ?: null;
        $extension = $file->guessExtension() ?: $file->getClientOriginalExtension() ?: null;

        $stream = @fopen($file->getRealPath(), 'r');

        if ($stream === false) {
            throw new ApiException('The uploaded file could not be read.');
        }

        try {
            return $this->store($stream, $directory, $title, $extension, $mimeType, $file->getSize() ?: null, $isPrivate);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    private function uploadBase64(string $file, string $directory): UploadedMediaData
    {
        $binary = base64_decode((string) preg_replace('#^data:[^;]+;base64,#i', '', $file), true);

        if ($binary === false || $binary === '') {
            throw new ApiException('The file is not valid base64.');
        }

        $mimeType = (new finfo(FILEINFO_MIME_TYPE))->buffer($binary) ?: null;
        $extension = $mimeType ? (new MimeTypes)->getExtensions($mimeType)[0] ?? null : null;

        return $this->store($binary, $directory, 'media', $extension, $mimeType, strlen($binary));
    }

    /**
     * @param  string|resource  $contents
     */
    private function store(mixed $contents, string $directory, string $title, ?string $extension, ?string $mimeType, ?int $size, bool $isPrivate = false): UploadedMediaData
    {
        $resourceType = $this->resourceType($mimeType);
        $name = ($isPrivate ? 'private' : (Str::slug($title) ?: 'media')).'-'.Str::lower(Str::random(12));
        $path = trim($directory, '/').'/'.($resourceType === 'raw' && $extension ? "{$name}.{$extension}" : $name);
        $path = ltrim($path, '/');

        $stored = $this->attempt(fn (): bool => $this->disk()->put($path, $contents, [
            'options' => ['resource_type' => $resourceType, ...($isPrivate ? ['type' => self::PRIVATE_TYPE] : [])],
        ]));

        if (! $stored) {
            throw new ApiException('The file could not be uploaded. Please try again.', 502);
        }

        return new UploadedMediaData(
            retrievalId: $path,
            url: $isPrivate ? null : $this->url($path),
            title: $title,
            extension: $extension,
            mimeType: $mimeType,
            size: $size,
            resourceType: $resourceType,
        );
    }

    private function resourceType(?string $mimeType): string
    {
        return match (true) {
            $mimeType === null => 'raw',
            str_starts_with($mimeType, 'image/') => 'image',
            str_starts_with($mimeType, 'video/'), str_starts_with($mimeType, 'audio/') => 'video',
            default => 'raw',
        };
    }

    /**
     * The id Cloudinary knows the file by: ours, inside the disk's folder.
     */
    private function publicId(string $retrievalId): string
    {
        return ltrim(trim((string) config('filesystems.disks.'.self::DISK.'.folder'), '/').'/'.$retrievalId, '/');
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function attempt(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (Throwable $exception) {
            Log::warning('Cloudinary request failed', ['exception' => $exception::class, 'message' => $exception->getMessage()]);

            throw new ApiException('The media service is unavailable. Please try again.', 502, $exception);
        }
    }

    private function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Community\AdaptiveVideo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use finfo;

class CommunityMediaUploadApiController extends Controller
{
    private const CHUNK_BYTES = 8 * 1024 * 1024;
    private const MAX_IMAGE_BYTES = 100 * 1024 * 1024;
    private const MAX_VIDEO_BYTES = 2 * 1024 * 1024 * 1024;

    public function initialize(Request $request): JsonResponse
    {
        $data = $request->validate([
            'file_name' => ['required', 'string', 'max:255'],
            'file_size' => ['required', 'integer', 'min:1', 'max:2147483648'],
            'mime_type' => ['required', 'string', 'max:100'],
            'media_type' => ['required', 'in:image,video'],
        ]);
        $this->validateMedia($data['media_type'], $data['mime_type'], (int) $data['file_size'], $data['file_name']);

        $userId = (int) $request->user()->id;
        $this->removeExpiredUploads($userId);
        $id = (string) Str::uuid();
        $directory = $this->directory($userId, $id);
        $local = Storage::disk('local');
        $local->makeDirectory($directory);
        $local->put($directory.'/metadata.json', json_encode([
            'user_id' => (int) $request->user()->id,
            'file_name' => basename($data['file_name']),
            'file_size' => (int) $data['file_size'],
            'mime_type' => $data['mime_type'],
            'media_type' => $data['media_type'],
            'created_at' => now()->timestamp,
        ], JSON_THROW_ON_ERROR));

        return response()->json(['data' => [
            'upload_id' => $id,
            'chunk_size' => self::CHUNK_BYTES,
            'total_chunks' => (int) ceil($data['file_size'] / self::CHUNK_BYTES),
        ]], 201);
    }

    public function storeChunk(Request $request, string $uploadId): JsonResponse
    {
        $metadata = $this->metadata($request, $uploadId);
        $data = $request->validate([
            'chunk_index' => ['required', 'integer', 'min:0'],
            'total_chunks' => ['required', 'integer', 'min:1', 'max:256'],
            'chunk' => ['required', 'file', 'max:9216'],
        ]);
        // Multipart form fields arrive as strings, even when Laravel validates
        // them with the `integer` rule. Normalize them before strict comparisons.
        $chunkIndex = (int) $data['chunk_index'];
        $totalChunks = (int) $data['total_chunks'];
        $expectedChunks = (int) ceil($metadata['file_size'] / self::CHUNK_BYTES);
        abort_unless($totalChunks === $expectedChunks && $chunkIndex < $expectedChunks, 422, 'Invalid upload chunk index.');
        $expectedSize = $chunkIndex === $expectedChunks - 1
            ? $metadata['file_size'] - ($chunkIndex * self::CHUNK_BYTES)
            : self::CHUNK_BYTES;
        abort_unless((int) $request->file('chunk')->getSize() === $expectedSize, 422, 'Upload chunk size mismatch.');

        $path = $this->directory((int) $request->user()->id, $uploadId).'/chunks/'.$data['chunk_index'].'.part';
        $stored = Storage::disk('local')->putFileAs(dirname($path), $request->file('chunk'), basename($path));
        abort_if($stored === false, 500, 'Unable to save upload chunk.');
        return response()->json(['data' => ['chunk_index' => $data['chunk_index']]]);
    }

    public function complete(Request $request, string $uploadId): JsonResponse
    {
        $metadata = $this->metadata($request, $uploadId);
        if (!empty($metadata['media_url'])) {
            return response()->json(['data' => [
                'media_url' => $metadata['media_url'],
                'media_type' => $metadata['media_type'],
                'file_size' => (int) $metadata['file_size'],
                'mime_type' => $metadata['stored_mime_type'] ?? $metadata['mime_type'],
            ]], 201);
        }
        $directory = $this->directory((int) $request->user()->id, $uploadId);
        $local = Storage::disk('local');
        $public = Storage::disk('public');
        $chunks = (int) ceil($metadata['file_size'] / self::CHUNK_BYTES);
        $assembled = tempnam(sys_get_temp_dir(), 'community-media-');
        if ($assembled === false) throw new \RuntimeException('Unable to allocate upload assembly file.');

        try {
            $output = fopen($assembled, 'wb');
            if ($output === false) throw new \RuntimeException('Unable to assemble uploaded media.');
            try {
                for ($index = 0; $index < $chunks; $index++) {
                    $chunkPath = $directory.'/chunks/'.$index.'.part';
                    abort_unless($local->exists($chunkPath), 422, 'Upload is incomplete. Please retry the missing chunk.');
                    $input = $local->readStream($chunkPath);
                    if (!is_resource($input)) throw new \RuntimeException('Unable to read upload chunk.');
                    try {
                        if (stream_copy_to_stream($input, $output) === false) throw new \RuntimeException('Unable to assemble upload chunk.');
                    } finally {
                        fclose($input);
                    }
                }
            } finally {
                fclose($output);
            }

            abort_unless(filesize($assembled) === (int) $metadata['file_size'], 422, 'Uploaded media size does not match.');
            $detectedMime = (new finfo(FILEINFO_MIME_TYPE))->file($assembled) ?: '';
            $this->validateMedia($metadata['media_type'], $detectedMime, (int) $metadata['file_size'], $metadata['file_name']);

            $extension = strtolower(pathinfo($metadata['file_name'], PATHINFO_EXTENSION));
            $relativePath = 'community/'.Str::uuid().'.'.$extension;
            $stream = fopen($assembled, 'rb');
            if (!is_resource($stream) || !$public->writeStream($relativePath, $stream)) {
                if (is_resource($stream)) fclose($stream);
                throw new \RuntimeException('Unable to store uploaded media.');
            }
            fclose($stream);
            if ($metadata['media_type'] === 'video') app(AdaptiveVideo::class)->enqueue($relativePath);
            $url = url($public->url($relativePath));
            $metadata['media_url'] = $url;
            $metadata['stored_mime_type'] = $detectedMime;
            $local->put($directory.'/metadata.json', json_encode($metadata, JSON_THROW_ON_ERROR));
            $local->deleteDirectory($directory.'/chunks');

            return response()->json(['data' => [
                'media_url' => $url,
                'media_type' => $metadata['media_type'],
                'file_size' => (int) $metadata['file_size'],
                'mime_type' => $detectedMime,
            ]], 201);
        } finally {
            @unlink($assembled);
        }
    }

    public function cancel(Request $request, string $uploadId): JsonResponse
    {
        $this->metadata($request, $uploadId);
        Storage::disk('local')->deleteDirectory($this->directory((int) $request->user()->id, $uploadId));
        return response()->json(['data' => ['cancelled' => true]]);
    }

    private function metadata(Request $request, string $uploadId): array
    {
        abort_unless((bool) Str::isUuid($uploadId), 404);
        $path = $this->directory((int) $request->user()->id, $uploadId).'/metadata.json';
        abort_unless(Storage::disk('local')->exists($path), 404, 'Upload session not found or expired.');
        $metadata = json_decode(Storage::disk('local')->get($path), true);
        abort_unless(is_array($metadata) && (int) ($metadata['user_id'] ?? 0) === (int) $request->user()->id, 404);
        abort_if(now()->timestamp - (int) ($metadata['created_at'] ?? 0) > 86400, 410, 'Upload session expired.');
        return $metadata;
    }

    private function removeExpiredUploads(int $userId): void
    {
        $disk = Storage::disk('local');
        $root = 'community-uploads/'.$userId;
        foreach ($disk->directories($root) as $directory) {
            $metadataPath = $directory.'/metadata.json';
            if (!$disk->exists($metadataPath)) {
                $disk->deleteDirectory($directory);
                continue;
            }
            $metadata = json_decode($disk->get($metadataPath), true);
            if (!is_array($metadata) || now()->timestamp - (int) ($metadata['created_at'] ?? 0) > 86400) {
                $disk->deleteDirectory($directory);
            }
        }
    }

    private function directory(int $userId, string $uploadId): string
    {
        return 'community-uploads/'.$userId.'/'.$uploadId;
    }

    private function validateMedia(string $type, string $mime, int $size, string $name): void
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $images = ['image/jpeg' => ['jpg', 'jpeg'], 'image/png' => ['png'], 'image/gif' => ['gif'], 'image/webp' => ['webp']];
        $videos = ['video/mp4' => ['mp4', 'm4v'], 'video/quicktime' => ['mov'], 'video/webm' => ['webm']];
        $allowed = $type === 'image' ? $images : $videos;
        $max = $type === 'image' ? self::MAX_IMAGE_BYTES : self::MAX_VIDEO_BYTES;
        if (!isset($allowed[$mime]) || !in_array($extension, $allowed[$mime], true) || $size > $max) {
            throw ValidationException::withMessages(['media' => [$type === 'image'
                ? 'Choose a JPEG, PNG, GIF, or WebP image up to 100 MB.'
                : 'Choose an MP4, MOV, or WebM video up to 2 GB.']]);
        }
    }
}

<?php

declare(strict_types=1);

namespace EduSmart\services;

/**
 * Interface for private file storage operations (Supabase Storage in production, fake in unit tests).
 */
interface StorageServiceInterface
{
    public function upload(string $bucket, string $objectPath, string $localFilePath, string $mimeType): string;

    public function createSignedUrl(string $bucket, string $objectPath, int $expiresInSeconds = 300): string;

    public function delete(string $bucket, string $objectPath): void;
}

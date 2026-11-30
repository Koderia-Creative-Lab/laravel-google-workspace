<?php

namespace Koderia\GoogleWorkspace\Services;

use Google\Client as GoogleClient;
use Google\Service\Drive;
use Illuminate\Support\Facades\Log;
use Throwable;

class DriveService
{
    protected Drive $service;

    public function __construct(
        protected GoogleClient $client,
        protected bool $logging = true,
        ?Drive $service = null
    ) {
        $this->service = $service ?? new Drive($this->client);
    }

    public function createFolder(string $name, ?string $parentId = null): Drive\DriveFile|false
    {
        try {
            $metadata = [
                'name'     => $name,
                'mimeType' => 'application/vnd.google-apps.folder',
            ];
            if (!empty($parentId)) {
                $metadata['parents'] = [$parentId];
            }

            $file = new Drive\DriveFile($metadata);
            return $this->service->files->create($file, ['fields' => 'id, name, webViewLink']);
        } catch (Throwable $e) {
            $this->logError("Google Drive createFolder error [{$name}]: {$e->getMessage()}");
            return false;
        }
    }

    public function shareFile(string $fileId, string $email, string $role = 'reader'): Drive\Permission|false
    {
        try {
            $permission = new Drive\Permission([
                'type'         => 'user',
                'role'         => $role,
                'emailAddress' => $email,
            ]);

            return $this->service->permissions->create($fileId, $permission, ['sendNotificationEmail' => true]);
        } catch (Throwable $e) {
            $this->logError("Google Drive shareFile error [{$fileId} -> {$email}]: {$e->getMessage()}");
            return false;
        }
    }

    public function listFiles(array $params = []): array
    {
        try {
            $response = $this->service->files->listFiles($params);
            return $response->getFiles() ?? [];
        } catch (Throwable $e) {
            $this->logError("Google Drive listFiles error: {$e->getMessage()}");
            return [];
        }
    }

    protected function logError(string $message): void
    {
        if ($this->logging) {
            Log::error($message);
        }
    }
}

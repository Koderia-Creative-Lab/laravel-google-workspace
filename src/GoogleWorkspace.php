<?php

namespace Koderia\GoogleWorkspace;

use Google\Client as GoogleClient;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Log;
use Koderia\GoogleWorkspace\Services\CalendarService;
use Koderia\GoogleWorkspace\Services\ClassroomService;
use Koderia\GoogleWorkspace\Services\DirectoryService;
use Koderia\GoogleWorkspace\Services\DriveService;

class GoogleWorkspace
{
    protected GoogleClient $client;
    protected bool $isConfigured = false;
    protected bool $logging;
    protected string $timezone;

    protected ?DirectoryService $directoryService = null;
    protected ?ClassroomService $classroomService = null;
    protected ?CalendarService $calendarService = null;
    protected ?DriveService $driveService = null;

    public function __construct(array $config = [], ?GoogleClient $client = null)
    {
        $this->logging = (bool) ($config['logging'] ?? true);
        $this->timezone = (string) ($config['timezone'] ?? 'UTC');

        if ($client !== null) {
            $this->client = $client;
            $this->isConfigured = true;
            return;
        }

        $this->client = new GoogleClient();

        $caPath = $config['ca_bundle_path'] ?? self::detectCaBundlePath();
        $guzzleOptions = [
            'timeout'         => (int) ($config['timeout'] ?? 20),
            'connect_timeout' => (int) ($config['connect_timeout'] ?? 10),
        ];
        if (!empty($caPath)) {
            $guzzleOptions['verify'] = $caPath;
        }
        $this->client->setHttpClient(new GuzzleClient($guzzleOptions));

        $credentialsPath = $config['credentials_path'] ?? null;
        if (!empty($credentialsPath) && file_exists($credentialsPath)) {
            $this->client->setAuthConfig($credentialsPath);

            $scopes = $config['scopes'] ?? [
                'https://www.googleapis.com/auth/admin.directory.user',
                'https://www.googleapis.com/auth/admin.directory.group',
                'https://www.googleapis.com/auth/admin.directory.orgunit',
            ];
            $this->client->addScope($scopes);

            if (!empty($config['subject'])) {
                $this->client->setSubject($config['subject']);
            }

            $this->isConfigured = true;
        } elseif ($this->logging) {
            Log::warning('Google Workspace Service Account credentials file not found.');
        }
    }

    public static function detectCaBundlePath(): ?string
    {
        $candidates = [
            ini_get('curl.cainfo'),
            ini_get('openssl.cafile'),
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-bundle.crt',
            '/etc/ssl/ca-bundle.pem',
        ];

        foreach ($candidates as $path) {
            if (!empty($path) && file_exists($path)) {
                return $path;
            }
        }

        return null;
    }

    public function isReady(): bool
    {
        return $this->isConfigured;
    }

    public function getClient(): GoogleClient
    {
        return $this->client;
    }

    /**
     * Impersonate a different Google Workspace user dynamically (e.g., a lecturer for Classroom).
     */
    public function actingAs(string $email): self
    {
        $this->client->setSubject($email);
        return $this;
    }

    public function directory(): DirectoryService
    {
        return $this->directoryService ??= new DirectoryService($this->client, $this->logging);
    }

    public function classroom(): ClassroomService
    {
        return $this->classroomService ??= new ClassroomService($this->client, $this->logging);
    }

    public function calendar(): CalendarService
    {
        return $this->calendarService ??= new CalendarService($this->client, $this->timezone, $this->logging);
    }

    public function drive(): DriveService
    {
        return $this->driveService ??= new DriveService($this->client, $this->logging);
    }
}

<?php

namespace App\Support\Backup;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The few Dropbox API calls backups need, over Laravel's HTTP client. Access tokens live
 * four hours; the saved refresh token gets a new one when needed.
 */
final class Dropbox
{
    public const TOKEN_URL = 'https://api.dropboxapi.com/oauth2/token';

    private const API = 'https://api.dropboxapi.com/2';

    private const CONTENT = 'https://content.dropboxapi.com/2';

    /** Uploads go in pieces of this size, so a large dump never sits in memory whole. */
    private const CHUNK = 32 * 1024 * 1024;

    private ?string $token = null;

    public function __construct(private string $appKey, private string $appSecret, private string $refreshToken) {}

    public static function fromSettings(): self
    {
        return new self(BackupSettings::dropboxAppKey(), BackupSettings::dropboxAppSecret(), BackupSettings::dropboxRefreshToken());
    }

    public static function authorizeUrl(string $appKey): string
    {
        return 'https://www.dropbox.com/oauth2/authorize?'.http_build_query([
            'client_id' => $appKey,
            'response_type' => 'code',
            'token_access_type' => 'offline',
        ]);
    }

    /** One time: turn the code the admin pasted into a lasting refresh token. */
    public static function exchangeCode(string $appKey, string $appSecret, string $code): string
    {
        $response = Http::asForm()->timeout(20)->post(self::TOKEN_URL, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'client_id' => $appKey,
            'client_secret' => $appSecret,
        ]);

        if (! $response->successful() || ! is_string($response->json('refresh_token'))) {
            throw new RuntimeException('Dropbox did not accept that code: '.($response->json('error_description') ?? $response->status()));
        }

        return $response->json('refresh_token');
    }

    public function upload(string $localPath, string $path): void
    {
        $handle = fopen($localPath, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Cannot read {$localPath}.");
        }

        try {
            $session = $this->content('/files/upload_session/start', ['close' => false], (string) fread($handle, self::CHUNK))->json('session_id');
            $offset = (int) ftell($handle);

            while (! feof($handle)) {
                $chunk = (string) fread($handle, self::CHUNK);
                if ($chunk === '') {
                    break;
                }
                $this->content('/files/upload_session/append_v2', ['cursor' => ['session_id' => $session, 'offset' => $offset], 'close' => false], $chunk);
                $offset += strlen($chunk);
            }

            $this->content('/files/upload_session/finish', [
                'cursor' => ['session_id' => $session, 'offset' => $offset],
                'commit' => ['path' => $path, 'mode' => 'overwrite', 'mute' => true],
            ], '');
        } finally {
            fclose($handle);
        }
    }

    /** @return list<array<string, mixed>> */
    public function listFolder(string $folder): array
    {
        $response = $this->client()->post(self::API.'/files/list_folder', ['path' => rtrim($folder, '/')]);
        if ($response->status() === 409 && str_contains($response->body(), 'not_found')) {
            return []; // The first upload creates the folder.
        }

        $page = $this->ok($response)->json();
        $entries = $page['entries'] ?? [];
        while (! empty($page['has_more'])) {
            $page = $this->ok($this->client()->post(self::API.'/files/list_folder/continue', ['cursor' => $page['cursor']]))->json();
            $entries = array_merge($entries, $page['entries'] ?? []);
        }

        return $entries;
    }

    public function download(string $path, string $localPath): void
    {
        $this->ok($this->client()->withHeaders(['Dropbox-API-Arg' => json_encode(['path' => $path])])
            ->sink($localPath)->send('POST', self::CONTENT.'/files/download'));
    }

    public function delete(string $path): void
    {
        $this->ok($this->client()->post(self::API.'/files/delete_v2', ['path' => $path]));
    }

    /** @param  array<string, mixed>  $argument */
    private function content(string $endpoint, array $argument, string $body): Response
    {
        return $this->ok($this->client()
            ->withHeaders(['Dropbox-API-Arg' => json_encode($argument)])
            ->withBody($body, 'application/octet-stream')
            ->post(self::CONTENT.$endpoint));
    }

    private function client(): PendingRequest
    {
        return Http::withToken($this->token ??= $this->mint())->timeout(300);
    }

    private function mint(): string
    {
        if ($this->refreshToken === '') {
            throw new RuntimeException('Dropbox is not connected.');
        }

        $response = Http::asForm()->timeout(20)->post(self::TOKEN_URL, [
            'grant_type' => 'refresh_token',
            'refresh_token' => $this->refreshToken,
            'client_id' => $this->appKey,
            'client_secret' => $this->appSecret,
        ]);

        if (! $response->successful() || ! is_string($response->json('access_token'))) {
            throw new RuntimeException('Dropbox refused the saved connection; connect Dropbox again.');
        }

        return $response->json('access_token');
    }

    private function ok(Response $response): Response
    {
        if (! $response->successful()) {
            throw new RuntimeException('Dropbox error '.$response->status().': '.mb_substr($response->body(), 0, 200));
        }

        return $response;
    }
}

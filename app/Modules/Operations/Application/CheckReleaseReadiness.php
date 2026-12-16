<?php

namespace App\Modules\Operations\Application;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Str;

/**
 * The deployment defaults of docs/09, sections 2 and 13, as checks. Each names
 * the setting to change; none prints a secret's value.
 */
final readonly class CheckReleaseReadiness
{
    public function __construct(private Repository $config) {}

    /**
     * @return list<array{check: string, passed: bool, fix: string}>
     */
    public function __invoke(): array
    {
        $password = (string) $this->config->get('sift.admin.password');
        $backupKey = base64_decode(Str::chopStart((string) $this->config->get('sift.backup.key'), 'base64:'), true);

        return [
            $this->check('environment is production', $this->config->get('app.env') === 'production', 'APP_ENV=production'),
            $this->check('debug pages are off', $this->config->get('app.debug') === false, 'APP_DEBUG=false'),
            $this->check('application key is set', filled($this->config->get('app.key')), 'php artisan key:generate'),
            $this->check('served over HTTPS', str_starts_with((string) $this->config->get('app.url'), 'https://'), 'APP_URL=https://...'),
            $this->check('admin password is strong', strlen($password) >= 12 && $password !== 'password', 'ADMIN_PASSWORD of 12 characters or more'),
            $this->check('session cookie is secure', (bool) $this->config->get('session.secure'), 'SESSION_SECURE_COOKIE=true'),
            $this->check('session cookie is hidden from scripts', (bool) $this->config->get('session.http_only'), 'SESSION_HTTP_ONLY=true'),
            $this->check('session cookie stays same-site', in_array($this->config->get('session.same_site'), ['lax', 'strict'], true), 'SESSION_SAME_SITE=lax'),
            $this->check('queue runs on Redis', $this->config->get('queue.default') === 'redis', 'QUEUE_CONNECTION=redis'),
            $this->check('backups are encrypted', $backupKey !== false && strlen($backupKey) === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES, 'SIFT_BACKUP_KEY to 32 bytes of base64'),
        ];
    }

    /**
     * @return array{check: string, passed: bool, fix: string}
     */
    private function check(string $check, bool $passed, string $fix): array
    {
        return ['check' => $check, 'passed' => $passed, 'fix' => $fix];
    }
}

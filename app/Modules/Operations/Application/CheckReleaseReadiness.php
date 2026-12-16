<?php

namespace App\Modules\Operations\Application;

use Illuminate\Contracts\Config\Repository;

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
        $password = (string) $this->config->get('sift.owner.password');

        return [
            $this->check('environment is production', $this->config->get('app.env') === 'production', 'APP_ENV=production'),
            $this->check('debug pages are off', $this->config->get('app.debug') === false, 'APP_DEBUG=false'),
            $this->check('application key is set', filled($this->config->get('app.key')), 'php artisan key:generate'),
            $this->check('served over HTTPS', str_starts_with((string) $this->config->get('app.url'), 'https://'), 'APP_URL=https://...'),
            $this->check('owner password is strong', strlen($password) >= 12 && $password !== 'password', 'OWNER_PASSWORD of 12 characters or more'),
            $this->check('session cookie is secure', (bool) $this->config->get('session.secure'), 'SESSION_SECURE_COOKIE=true'),
            $this->check('session cookie is hidden from scripts', (bool) $this->config->get('session.http_only'), 'SESSION_HTTP_ONLY=true'),
            $this->check('session cookie stays same-site', in_array($this->config->get('session.same_site'), ['lax', 'strict'], true), 'SESSION_SAME_SITE=lax'),
            $this->check('queue runs on Redis', $this->config->get('queue.default') === 'redis', 'QUEUE_CONNECTION=redis'),
            $this->check('backups are encrypted', filled($this->config->get('sift.backup.key')), 'SIFT_BACKUP_KEY'),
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

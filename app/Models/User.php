<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Framework identity model that authenticates the single owner (docs/05, section 3).
 *
 * It lives in app/Models next to Tenant because authentication is an application
 * concern shared by all modules. Modules reference users only by UUID.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string $email
 * @property string $locale
 * @property string $timezone
 * @property CarbonImmutable|null $feed_last_visited_at
 * @property CarbonImmutable|null $feed_previous_visited_at
 */
#[Fillable(['tenant_id', 'name', 'email', 'password', 'locale', 'timezone'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, Notifiable, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'feed_last_visited_at' => 'immutable_datetime',
            'feed_previous_visited_at' => 'immutable_datetime',
        ];
    }

    /**
     * True for the configured owner account (case-insensitive email match).
     * Sift runs as a single-owner application, so this is the one role.
     */
    public function isOwner(): bool
    {
        $ownerEmail = strtolower((string) config('sift.owner.email'));

        return $ownerEmail !== '' && strtolower($this->email) === $ownerEmail;
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}

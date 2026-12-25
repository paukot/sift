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
 * Framework identity model that authenticates the admin and members (docs/05, section 3).
 *
 * It lives in app/Models next to Tenant because authentication is an application
 * concern shared by all modules. Modules reference users only by UUID.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string $email
 * @property UserRole|null $role null only on a model saved without one and not reloaded
 * @property string $locale
 * @property string $timezone
 * @property int|null $follow_up_days null when no follow-up is set on its own
 * @property CarbonImmutable|null $feed_last_visited_at
 * @property CarbonImmutable|null $feed_previous_visited_at
 */
#[Fillable(['tenant_id', 'name', 'email', 'password', 'locale', 'timezone', 'follow_up_days'])]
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
            'role' => UserRole::class,
            'follow_up_days' => 'integer',
            'feed_last_visited_at' => 'immutable_datetime',
            'feed_previous_visited_at' => 'immutable_datetime',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}

<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['person_id', 'name', 'email', 'password', 'role', 'permission_profile_id', 'access_reviewed_at', 'access_review_due_at'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'workspace_shortcuts'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            if (! $user->permission_profile_id && Schema::hasTable('permission_profiles')) {
                $slug = $user->role === 'admin' ? 'administrator' : ($user->role === 'technician' ? 'technician' : 'commercial');
                $user->permission_profile_id = PermissionProfile::where('slug', $slug)->value('id');
                $user->access_review_due_at ??= now()->addMonths((int) config('security.access_review_months', 3));
            }
        });
        static::saved(function (User $user): void {
            if ($user->person_id && $user->hasRole('technician', 'admin') && ($user->wasRecentlyCreated || $user->wasChanged(['person_id', 'role']))) {
                WorkOrderCrewMember::giveToUser($user);
            }
        });
        static::deleting(function (User $user): void {
            if ($user->person_id) {
                WorkOrderCrewMember::giveToPerson($user);
            }
        });
    }

    /**
     * People who can follow up company accounts; $keep stays listed so an existing assignment is not hidden.
     *
     * @return Collection<int, array{id: int, name: string}>
     */
    public static function withFinanceAccess(?int $keep = null): Collection
    {
        return static::orderBy('name')->get()
            ->filter(fn (User $user) => $user->id === $keep || $user->can('view-finance'))
            ->map(fn (User $user) => $user->only(['id', 'name']))->values()->toBase();
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function ensureMobileOperationsAreRetained(): void
    {
        abort_if(MobileOperation::query()->where('user_id', $this->getKey())->exists(), 409,
            __('This user cannot be deleted while mobile operations are retained.'));
    }

    public function permissionProfile(): BelongsTo
    {
        return $this->belongsTo(PermissionProfile::class);
    }

    public function permissionOverrides(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'user_permission_overrides')
            ->withPivot(['allowed', 'granted_by'])->withTimestamps();
    }

    public function staffProfile(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'person_id');
    }

    public function ownedOpportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class, 'owner_user_id');
    }

    public function fieldServiceProfile(): HasOne
    {
        return $this->hasOne(FieldServiceProfile::class);
    }

    public function analyticsAlerts(): HasMany
    {
        return $this->hasMany(AnalyticsAlert::class);
    }

    public function analyticsReportSubscriptions(): HasMany
    {
        return $this->hasMany(AnalyticsReportSubscription::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'workspace_shortcuts' => 'array',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'access_reviewed_at' => 'datetime',
            'access_review_due_at' => 'datetime',
        ];
    }
}

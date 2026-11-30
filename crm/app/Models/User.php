<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

class User extends Authenticatable
{
    use HasFactory, Notifiable, RecordsActivity, SoftDeletes;

    /** Credentials and sign-in bookkeeping stay out of the audit trail. */
    protected array $auditExclude = [
        'password', 'remember_token', 'last_login_at', 'last_login_ip',
        'failed_login_attempts', 'locked_until',
    ];

    protected $fillable = [
        'customer_id', 'vendor_id', 'role_id', 'designation_id', 'name', 'employee_code', 'email', 'phone',
        'avatar_path', 'timezone', 'password', 'is_active', 'must_change_password',
        'password_changed_at', 'last_login_at', 'last_login_ip', 'portal_mail_off', 'push_off', 'invited_at',
    ];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected static function booted(): void
    {
        // A new password also voids every "remember me" cookie, so a forgotten browser cannot sign back in with it.
        static::updating(function (User $user) {
            if ($user->isDirty('password') && $user->getOriginal('password') !== null) {
                $user->setRememberToken(\Illuminate\Support\Str::random(60));
            }
        });
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'portal_mail_off' => 'array',
            'push_off' => 'array',
            'invited_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    /** Resolved permission names, memoised for the request. */
    protected ?Collection $resolvedPermissions = null;

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    public function permissionOverrides(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'user_permission')
            ->withPivot('granted')
            ->withTimestamps();
    }

    public function operationTypes(): HasMany
    {
        return $this->hasMany(UserOperationType::class);
    }

    public function appDevices(): HasMany
    {
        return $this->hasMany(AppDevice::class);
    }

    public function loginLogs(): HasMany
    {
        return $this->hasMany(LoginLog::class);
    }

    /** True once an authenticator app has been set up AND proved with a correct code. */
    public function hasTwoFactor(): bool
    {
        // Checked on the stored (encrypted) value: whether a secret exists must not need decrypting it, so a secret
        // written under another APP_KEY cannot break the screens that only ask the question.
        return $this->two_factor_confirmed_at !== null && ($this->getAttributes()['two_factor_secret'] ?? null) !== null;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** A customer's or a transporter's own login, as opposed to a member of staff. */
    public function isPortalUser(): bool
    {
        return in_array($this->role?->slug, [Role::CUSTOMER, Role::TRANSPORTER], true);
    }

    public function isAdmin(): bool
    {
        return $this->role?->slug === Role::ADMIN;
    }

    /**
     * Role permissions, then per-user overrides layered on top.
     * A granted=false override removes a permission the role would otherwise give.
     */
    public function resolvedPermissions(): Collection
    {
        if ($this->resolvedPermissions !== null) {
            return $this->resolvedPermissions;
        }

        // A switched-off role grants nothing; its users can still sign in, but see only what is given to them personally.
        $names = $this->role?->is_active
            ? $this->role->permissions()->pluck('name')
            : collect();

        foreach ($this->permissionOverrides as $permission) {
            if ($permission->pivot->granted) {
                $names->push($permission->name);
            } else {
                $names = $names->reject(fn ($n) => $n === $permission->name);
            }
        }

        return $this->resolvedPermissions = $names->unique()->values();
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        return $this->resolvedPermissions()->contains($permission);
    }

    /**
     * Operation types this user may see. An empty set means unrestricted,
     * which is how Admin and head-office Finance users are configured.
     */
    public function allowedOperationTypes(): array
    {
        return $this->operationTypes->pluck('operation_type')->all();
    }

    public function isOperationScoped(): bool
    {
        return ! $this->isAdmin() && count($this->allowedOperationTypes()) > 0;
    }

    /**
     * Whether this account may be signed in at all: the login itself is active, and for a customer's or transporter's
     * login, so is the company it belongs to. Checked at sign-in and again on every request.
     */
    public function canSignIn(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        return match ($this->role?->slug) {
            Role::CUSTOMER => (bool) $this->customer?->is_active,
            Role::TRANSPORTER => (bool) $this->vendor?->is_active,
            default => true,
        };
    }

    /** The reset link goes out through the editable, logged email template rather than a fixed message. */
    public function sendPasswordResetNotification($token): void
    {
        // A deactivated account (or one whose company is deactivated) gets no link; the requester still sees the same neutral answer.
        if (! $this->canSignIn()) {
            return;
        }

        // A customer resets on the customer pages; staff on the staff ones.
        $route = $this->role?->slug === Role::CUSTOMER ? 'customer.password.reset' : 'password.reset';
        $link = url(route($route, ['token' => $token, 'email' => $this->email], false));

        app(\App\Services\Mail\TemplatedMail::class)->send('password.reset', $this->email, $this->name, [
            'name' => $this->name,
            'link' => $link,
            'minutes' => (int) config('auth.passwords.users.expire', 60),
        ], $this);
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];
        $letters = array_map(fn ($p) => mb_substr($p, 0, 1), array_slice($parts, 0, 2));

        return mb_strtoupper(implode('', $letters)) ?: 'U';
    }
}

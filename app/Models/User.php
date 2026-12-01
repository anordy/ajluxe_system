<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    public const ADMIN = 'admin';
    public const MANAGER = 'manager';
    public const MECHANIC = 'mechanic';
    public const STAFF = 'staff';
    public const WORKSHOP = 'workshop_manager';

    /** role => label shown in the app */
    public const ROLES = [
        self::ADMIN    => 'Administrator',
        self::MANAGER  => 'Manager',
        self::WORKSHOP => 'Workshop Manager',
        self::MECHANIC => 'Mechanic',
        self::STAFF    => 'Sales Staff',
    ];

    protected $fillable = [
        'name', 'username', 'email', 'phone', 'role', 'is_active',
        'must_change_password', 'last_login_at', 'password', 'signature_path',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password'             => 'hashed',
            'is_active'            => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at'        => 'datetime',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ADMIN;
    }

    /** Has any of these permissions (see App\Support\Permissions). allows('pos'), allows('sales.view', 'pos') */
    public function allows(string ...$permissions): bool
    {
        foreach ($permissions as $perm) {
            if (\App\Support\Permissions::roleHas((string) $this->role, $perm)) {
                return true;
            }
        }

        return false;
    }

    /** hasRole('admin', 'manager') */
    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->role] ?? ucfirst($this->role);
    }

    public function initials(): string
    {
        return collect(explode(' ', trim($this->name)))->filter()->take(2)
            ->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }
}

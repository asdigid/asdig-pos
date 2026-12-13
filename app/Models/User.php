<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Auth\RolePermissions;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ACCESS_ROLES = [
        'staff' => 'Staff',
        'supervisor' => 'Supervisor',
        'manager' => 'Manager',
        'admin' => 'Owner (Admin)',
    ];

    public function accessRole(): string
    {
        return match (true) {
            $this->is_admin === true => 'admin',
            $this->is_manager === true => 'manager',
            $this->is_supervisor === true => 'supervisor',
            default => 'staff',
        };
    }

    public function customRole(): BelongsTo
    {
        return $this->belongsTo(PosRecord::class, 'custom_role_id')->where('kind', 'roles');
    }

    public function roleName(): string
    {
        return $this->customRole?->title ?? self::ACCESS_ROLES[$this->accessRole()];
    }

    private ?array $modulePermissions = null;

    public function hasModulePermission(string $module, string $action): bool
    {
        if ($this->is_admin) {
            return true;
        }

        $this->modulePermissions ??= RolePermissions::forUser($this);
        $actions = $this->modulePermissions[$module] ?? [];

        return in_array('view', $actions, true) && in_array($action, $actions, true);
    }

    public function canManageRegisterStock(): bool
    {
        return $this->hasModulePermission('register-stock', 'add');
    }

    public function firstBackOfficeModule(): ?string
    {
        foreach (array_keys(RolePermissions::modules()) as $module) {
            if (\Illuminate\Support\Facades\Route::has("admin.$module") && RolePermissions::adminRoute($this, $module)) {
                return "admin.$module";
            }
        }

        return null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'is_manager' => 'boolean',
            'is_supervisor' => 'boolean',
            'is_enabled' => 'boolean',
        ];
    }
}

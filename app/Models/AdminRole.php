<?php

namespace App\Models;

use App\Support\AdminAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A named set of admin permissions (26 Dec 2026). Admin accounts hold one.
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property array<string, string> $permissions section => view|manage
 * @property bool $is_super
 */
class AdminRole extends Model
{
    protected $fillable = ['name', 'description', 'permissions', 'is_super'];

    /**
     * The super admin role is never edited, so nothing can take its access away.
     */
    public const SUPER_NAME = 'Super admin';

    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'is_super' => 'boolean',
        ];
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'admin_role_id');
    }

    /**
     * The level this role gives on one section: the super admin has everything.
     */
    public function levelFor(string $section): string
    {
        if ($this->is_super) {
            return AdminAccess::MANAGE;
        }

        $level = $this->permissions[$section] ?? null;

        return AdminAccess::isLevel($level) ? $level : AdminAccess::NONE;
    }

    /**
     * Only the sections this role gives access to, for display and the sidebar.
     *
     * @return array<string, string>
     */
    public function grantedSections(): array
    {
        return $this->is_super ? AdminAccess::everything() : AdminAccess::clean($this->permissions ?? []);
    }

    public static function superRole(): self
    {
        return static::query()->where('is_super', true)->orderBy('id')->firstOrFail();
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\HasDatatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * med-expo role: a type (config/role.php) plus a JSON list of permission values
 * from config/user-access.php. Users hold roles through role_user.
 */
class Role extends Model
{
    use HasDatatable, SoftDeletes;

    public array $searchable = ['name', 'slug'];

    protected $fillable = ['name', 'slug', 'type', 'description', 'allow_mobile_login', 'permissions'];

    protected $casts = [
        'permissions' => 'array',
        'allow_mobile_login' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (Role $role) {
            $role->slug ??= Str::slug($role->name);
            $role->created_by = $role->updated_by = auth()->id();
        });
        static::updating(fn (Role $role) => $role->updated_by = auth()->id());
        static::deleted(fn (Role $role) => $role->forceFill(['deleted_by' => auth()->id()])->saveQuietly());
    }

    public static function superAdmin(): ?self
    {
        return static::where('slug', config('role.super_admin_slug'))->first();
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    public function isLocked(): bool
    {
        return in_array($this->slug, config('role.locked_slugs', []), true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->slug === config('role.super_admin_slug');
    }
}

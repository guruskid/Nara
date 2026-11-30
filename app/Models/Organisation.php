<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Organisation extends Model
{
    protected $guarded = [];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(OrganisationMember::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'organisation_members')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function apiClients(): HasMany
    {
        return $this->hasMany(ApiClient::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(OrganisationInvitation::class);
    }

    public function roleFor(User $user): ?string
    {
        if ($this->owner_user_id === $user->id) {
            return 'owner';
        }

        return $this->members()->where('user_id', $user->id)->value('role');
    }

    public function canManage(User $user): bool
    {
        return in_array($this->roleFor($user), ['owner', 'admin'], true);
    }

    public function isOwner(User $user): bool
    {
        return $this->owner_user_id === $user->id;
    }
}

<?php

namespace App\Models;

use App\Services\FacebookProfileIdentifier;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

#[Fillable(['email_account_id', 'name', 'password', 'facebook_identifier', 'social_network', 'status', 'created_by'])]
class Profile extends Model
{
    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
        ];
    }

    public function setFacebookIdentifierAttribute(?string $value): void
    {
        $this->attributes['facebook_identifier'] = FacebookProfileIdentifier::normalize($value);
    }

    public function emailAccount()
    {
        return $this->belongsTo(EmailAccount::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function users()
    {
        return $this->belongsToMany(User::class);
    }

    public function facebookUsers(): HasMany
    {
        return $this->hasMany(FacebookUser::class);
    }

    public function facebookImportLogs(): HasMany
    {
        return $this->hasMany(FacebookImportLog::class);
    }

    public function facebookComments(): HasManyThrough
    {
        return $this->hasManyThrough(FacebookComment::class, FacebookUser::class, 'profile_id', 'facebook_user_id', 'id', 'id');
    }

    public function facebookReactions(): HasManyThrough
    {
        return $this->hasManyThrough(FacebookReaction::class, FacebookUser::class, 'profile_id', 'facebook_user_id', 'id', 'id');
    }

    public function facebookCommentsThroughImports(): HasManyThrough
    {
        return $this->hasManyThrough(FacebookComment::class, FacebookImportLog::class, 'profile_id', 'import_log_id', 'id', 'id');
    }

    public function facebookReactionsThroughImports(): HasManyThrough
    {
        return $this->hasManyThrough(FacebookReaction::class, FacebookImportLog::class, 'profile_id', 'import_log_id', 'id', 'id');
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(Evidence::class);
    }

    public function facebookFriendActivities(): HasMany
    {
        return $this->hasMany(FacebookFriendActivity::class);
    }
}

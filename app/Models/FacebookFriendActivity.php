<?php

namespace App\Models;

use Database\Factories\FacebookFriendActivityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'profile_id',
    'evidence_text_import_id',
    'friend_name',
    'activity_type',
    'occurred_at',
    'source_fingerprint',
    'source_line',
    'activity_text',
])]
class FacebookFriendActivity extends Model
{
    /** @use HasFactory<FacebookFriendActivityFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'source_line' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    public function evidenceTextImport(): BelongsTo
    {
        return $this->belongsTo(EvidenceTextImport::class);
    }
}

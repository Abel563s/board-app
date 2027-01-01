<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GuidelineDocument extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_current' => 'boolean',
            'publication_date' => 'date',
        ];
    }

    /** @return HasMany<GuidelineDocument, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(self::class, 'family_id', 'family_id')->orderByDesc('version');
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}

<?php

namespace App\Models;

use Database\Factories\LoveStoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoveStory extends Model
{
    /** @use HasFactory<LoveStoryFactory> */
    use HasFactory;

    protected $fillable = [
        'invitation_id',
        'title',
        'story_date',
        'description',
        'photo_path',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'story_date' => 'date',
            'sort_order' => 'integer',
        ];
    }

    public function invitation(): BelongsTo
    {
        return $this->belongsTo(Invitation::class);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('story_date')->orderBy('id');
    }

    public function formattedDate(): string
    {
        if (! $this->story_date) {
            return '-';
        }

        return $this->story_date->locale('id')->translatedFormat('d F Y');
    }

    public function formattedYearOrMonth(): string
    {
        if (! $this->story_date) {
            return '';
        }

        return $this->story_date->locale('id')->translatedFormat('F Y');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Material extends Model
{
    use HasFactory;

    public const TYPE_ARTICLE = 'article';

    public const TYPE_VIDEO = 'video';

    public const TYPE_QUIZ = 'quiz';

    /** @var list<string> */
    public const TYPES = [self::TYPE_ARTICLE, self::TYPE_VIDEO, self::TYPE_QUIZ];

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    protected $fillable = [
        'type',
        'title',
        'summary',
        'status',
        'published_at',
        'blocks',
        'youtube_video_id',
        'quiz_duration_minutes',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'blocks' => 'array',
            'quiz_duration_minutes' => 'integer',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function quizQuestions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class)->orderBy('position');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class)->orderByDesc('submitted_at');
    }

    public function scopeOwnedBy(Builder $query, User $owner): Builder
    {
        return $query->where('owner_id', $owner->getKey());
    }

    public function scopeOfType(Builder $query, ?string $type): Builder
    {
        return $type && in_array($type, self::TYPES, true)
            ? $query->where('type', $type)
            : $query;
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED)
            ->whereNotNull('published_at');
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED && $this->published_at !== null;
    }

    public function youtubeEmbedUrl(): ?string
    {
        if ($this->type !== self::TYPE_VIDEO
            || ! is_string($this->youtube_video_id)
            || preg_match('/^[A-Za-z0-9_-]{11}$/D', $this->youtube_video_id) !== 1) {
            return null;
        }

        return 'https://www.youtube-nocookie.com/embed/'.$this->youtube_video_id;
    }
}

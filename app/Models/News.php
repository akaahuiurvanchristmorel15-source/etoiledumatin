<?php

namespace App\Models;

use App\Enums\NewsType;
use Database\Factories\NewsFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class News extends Model
{
    /** @use HasFactory<NewsFactory> */
    use HasFactory;

    protected $fillable = [
        'book_id',
        'title',
        'slug',
        'type',
        'excerpt',
        'content',
        'cover_image',
        'event_date',
        'location',
        'meeting_url',
        'donations_enabled',
        'donation_min',
        'donation_max',
        'published_at',
        'is_published',
    ];

    protected function casts(): array
    {
        return [
            'type' => NewsType::class,
            'event_date' => 'datetime',
            'published_at' => 'datetime',
            'is_published' => 'boolean',
            'donations_enabled' => 'boolean',
            'donation_min' => 'integer',
            'donation_max' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (News $news) {
            if (empty($news->slug)) {
                $news->slug = Str::slug($news->title);
            }
        });
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function donations(): HasMany
    {
        return $this->hasMany(Donation::class);
    }

    /**
     * Option « Soutenir la conférence » : dons ouverts, dans la fourchette fixée.
     */
    public function acceptsDonations(): bool
    {
        return $this->donations_enabled && $this->type->allowsDonations() && $this->donation_min && $this->donation_max;
    }

    /**
     * Actualités visibles par les lecteurs : publiées et dont la date de publication est passée.
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function isVisible(): bool
    {
        return $this->is_published && $this->published_at?->isPast();
    }

    /**
     * Conférence en ligne : un lien de visioconférence est renseigné.
     */
    public function isOnline(): bool
    {
        return filled($this->meeting_url);
    }

    /**
     * Le lien reste proposé jusqu'à 6 heures après l'heure annoncée (ou tant qu'aucune date n'est fixée).
     */
    public function canStillBeJoined(): bool
    {
        return $this->isOnline() && ($this->event_date === null || $this->event_date->gt(now()->subHours(6)));
    }

    /**
     * Image de partage et de vignette : la couverture, sinon celle du livre lié, sinon le logo.
     */
    public function coverUrl(): string
    {
        return match (true) {
            (bool) $this->cover_image => asset($this->cover_image),
            (bool) $this->book?->cover_image => asset($this->book->cover_image),
            default => Setting::brandUrl('logo'),
        };
    }
}

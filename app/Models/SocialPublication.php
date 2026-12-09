<?php

namespace App\Models;

use App\Enums\SocialNetwork;
use App\Enums\SocialPublicationStatus;
use Database\Factories\SocialPublicationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Un post de la file de publications : un texte pour un réseau, lié ou non à un article ou
 * un projet, qui part à sa date une fois validé. Les agents proposent (brouillon), le
 * développeur valide ; publier un article ou un projet en mode auto le programme directement.
 */
class SocialPublication extends Model
{
    /** @use HasFactory<SocialPublicationFactory> */
    use HasFactory;

    public const SOURCE_AUTO = 'auto';

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_AGENT = 'agent';

    /** @var list<string> */
    protected $fillable = [
        'network',
        'locale',
        'body',
        'link',
        'status',
        'source',
        'scheduled_at',
        'published_at',
        'external_id',
        'external_url',
        'error',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'network' => SocialNetwork::class,
        'status' => SocialPublicationStatus::class,
        'scheduled_at' => 'datetime',
        'published_at' => 'datetime',
    ];

    /** @return MorphTo<Model, $this> */
    public function publishable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Les publications validées dont l'heure est venue.
     *
     * @param  Builder<SocialPublication>  $query
     */
    public function scopeDue(Builder $query): void
    {
        $query->where('status', SocialPublicationStatus::Scheduled)
            ->where(fn (Builder $query) => $query->whereNull('scheduled_at')->orWhere('scheduled_at', '<=', now()));
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [SocialPublicationStatus::Draft, SocialPublicationStatus::Scheduled, SocialPublicationStatus::Failed], true);
    }
}

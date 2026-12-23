<?php

namespace App\Models;

use App\Concerns\PlacesNewAtEnd;
use App\Enums\ProjectStatus;
use App\Services\Social\SocialPublisher;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Translatable\HasTranslations;

class Project extends Model implements HasMedia
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory, HasTranslations, InteractsWithMedia, PlacesNewAtEnd, SoftDeletes;

    /** @var array<int, string> */
    protected $translatable = ['title', 'tagline', 'role', 'client', 'platform', 'context', 'challenges', 'realization', 'result'];

    /** @var list<string> */
    protected $fillable = [
        'title',
        'slug',
        'tagline',
        'role',
        'client',
        'platform',
        'context',
        'challenges',
        'realization',
        'decisions',
        'result',
        'key_figures',
        'started_on',
        'ended_on',
        'team_size',
        'accent_color',
        'repo_url',
        'github_repository',
        'demo_url',
        'is_featured',
        'is_open_source',
        'status',
        'sort_order',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'is_featured' => 'boolean',
        'is_open_source' => 'boolean',
        'key_figures' => 'array',
        'decisions' => 'array',
        // Sérialisés en mois (AAAA-MM), le format des champs de l'administration et de l'API.
        'started_on' => 'date:Y-m',
        'ended_on' => 'date:Y-m',
        'team_size' => 'integer',
        'status' => ProjectStatus::class,
    ];

    /**
     * Liens publics de l'étude de cas, par langue ; null tant que le projet n'est pas publié.
     *
     * @return array{fr: string, en: string}|null
     */
    public function publicUrls(): ?array
    {
        if ($this->status !== ProjectStatus::Published) {
            return null;
        }

        return [
            'fr' => route('projects.show', ['locale' => 'fr', 'project' => $this->slug]),
            'en' => route('projects.show', ['locale' => 'en', 'project' => $this->slug]),
        ];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('cover')->singleFile();
        $this->addMediaCollection('gallery');
    }

    /** @return BelongsToMany<Domain, $this> */
    public function domains(): BelongsToMany
    {
        return $this->belongsToMany(Domain::class, 'project_domain');
    }

    /** @return BelongsToMany<JobProfile, $this> */
    public function jobProfiles(): BelongsToMany
    {
        return $this->belongsToMany(JobProfile::class, 'project_job_profile');
    }

    /** @return BelongsToMany<Technology, $this> */
    public function technologies(): BelongsToMany
    {
        return $this->belongsToMany(Technology::class, 'project_technology');
    }

    /**
     * Groupes de projets liés (App Station+Registra, GESMAR+GesmarVerif...).
     * La relation étant conceptuellement symétrique, les deux sens doivent être
     * attachés explicitement (attach() dans les deux sens) lors de la liaison.
     */
    /** @return BelongsToMany<Project, $this> */
    public function relatedProjects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_related', 'project_id', 'related_project_id');
    }

    /** @return MorphToMany<Testimonial, $this> */
    public function testimonials(): MorphToMany
    {
        return $this->morphToMany(Testimonial::class, 'subject', 'testimonial_subjects');
    }

    /** @return HasMany<ProfessionalReference, $this> */
    public function professionalReferences(): HasMany
    {
        return $this->hasMany(ProfessionalReference::class);
    }

    /**
     * Distinctions obtenues dans ce contexte.
     *
     * @return MorphMany<Distinction, $this>
     */
    public function distinctions(): MorphMany
    {
        return $this->morphMany(Distinction::class, 'distinguishable');
    }

    /**
     * Ses annonces sur les réseaux (file de publications).
     *
     * @return MorphMany<SocialPublication, $this>
     */
    public function socialPublications(): MorphMany
    {
        return $this->morphMany(SocialPublication::class, 'publishable');
    }

    /** Un projet qui passe en publié est annoncé sur les réseaux en mode auto. */
    protected static function booted(): void
    {
        static::saved(function (Project $project): void {
            if ($project->status === ProjectStatus::Published && $project->wasChanged('status')) {
                app(SocialPublisher::class)->queueForProject($project);
            }
        });
    }
}

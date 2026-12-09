<?php

namespace Database\Factories;

use App\Enums\SocialNetwork;
use App\Enums\SocialPublicationStatus;
use App\Models\SocialPublication;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SocialPublication>
 */
class SocialPublicationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'network' => SocialNetwork::Linkedin,
            'locale' => 'fr',
            'body' => fake()->paragraph(),
            'link' => fake()->url(),
            'status' => SocialPublicationStatus::Scheduled,
            'source' => SocialPublication::SOURCE_MANUAL,
            'scheduled_at' => now()->subMinute(),
        ];
    }

    public function draft(): static
    {
        return $this->state(['status' => SocialPublicationStatus::Draft, 'source' => SocialPublication::SOURCE_AGENT]);
    }

    public function failed(): static
    {
        return $this->state(['status' => SocialPublicationStatus::Failed, 'error' => 'LinkedIn a refusé le post.']);
    }
}

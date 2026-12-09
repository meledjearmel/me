<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Post;
use App\Models\Project;
use App\Models\SocialPublication;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SocialPublication
 */
class SocialPublicationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $publishable = $this->publishable;

        return [
            'id' => $this->id,
            'network' => $this->network->value,
            'network_label' => $this->network->label(),
            /** @var 'draft'|'scheduled'|'published'|'failed'|'cancelled' */
            'status' => $this->status->value,
            /** @var 'auto'|'manual'|'agent' */
            'source' => $this->source,
            'locale' => $this->locale,
            'body' => $this->body,
            'link' => $this->link,
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
            'published_at' => $this->published_at?->toIso8601String(),
            'external_url' => $this->external_url,
            'error' => $this->error,
            'is_editable' => $this->isEditable(),
            /** L'article ou le projet annoncé, s'il y en a un. */
            'subject' => match (true) {
                $publishable instanceof Post => ['type' => 'post', 'id' => $publishable->id, 'title' => $publishable->getTranslation('title', 'fr')],
                $publishable instanceof Project => ['type' => 'project', 'id' => $publishable->id, 'title' => $publishable->getTranslation('title', 'fr')],
                default => null,
            },
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

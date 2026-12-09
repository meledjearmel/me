<?php

namespace App\Mcp\Tools;

use App\Services\SiteHealth;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get-health')]
#[Description('État de santé du site pour la surveillance : statut global (ok, warning, critical), problèmes résumés en français, tâches en échec, file d\'attente bloquée, republications ratées et dernières erreurs du journal (24 h). Si le statut n\'est pas ok, préviens le développeur avec notify-owner, sans renvoyer la même alerte à chaque passage.')]
#[IsReadOnly]
class GetHealthTool extends Tool
{
    public function handle(Request $request, SiteHealth $health): Response
    {
        return Response::json($health->check());
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}

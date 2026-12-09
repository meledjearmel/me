<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\SiteHealth;
use Illuminate\Http\JsonResponse;

/**
 * @tags Santé du site
 */
class HealthController extends Controller
{
    /**
     * État de santé du site
     *
     * Statut global (`ok`, `warning`, `critical`), problèmes résumés, tâches en échec, file
     * d'attente (`stalled` si la plus ancienne tâche attend depuis 15 min ou plus),
     * republications ratées et erreurs du journal des dernières 24 h. Les agents de
     * surveillance lisent la même chose avec l'outil MCP `get-health`.
     */
    public function __invoke(SiteHealth $health): JsonResponse
    {
        return response()->json($health->check());
    }
}

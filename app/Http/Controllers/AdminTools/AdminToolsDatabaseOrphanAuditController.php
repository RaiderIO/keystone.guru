<?php

namespace App\Http\Controllers\AdminTools;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminToolsDatabaseOrphanAuditBatchRequest;
use App\Service\Database\Dtos\OrphanAuditRelation;
use App\Service\Database\OrphanAuditService;
use App\Service\Database\OrphanAuditServiceInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class AdminToolsDatabaseOrphanAuditController extends Controller
{
    /** Below an AWS ALB's default 60 second idle timeout, so a slow relation reports a timeout instead of a 504. */
    private const int RELATION_TIMEOUT_SECONDS = 45;

    public function index(OrphanAuditServiceInterface $orphanAuditService): View
    {
        $relations = $orphanAuditService->discoverRelations(true)
            ->map(static fn(OrphanAuditRelation $relation): array => [
                ...$relation->toArray(),
                'auditable' => $relation->isAuditable(),
                'combatlog' => $relation->touchesConnection(OrphanAuditService::COMBAT_LOG_CONNECTION),
            ])
            ->values();

        return view('admin.tools.database.orphanaudit', [
            'relations'      => $relations,
            'timeoutSeconds' => self::RELATION_TIMEOUT_SECONDS,
        ]);
    }

    public function batch(
        AdminToolsDatabaseOrphanAuditBatchRequest $request,
        OrphanAuditServiceInterface               $orphanAuditService,
    ): JsonResponse {
        return response()->json(
            $orphanAuditService->auditRelation($request->getRelation(), self::RELATION_TIMEOUT_SECONDS)->toArray(),
        );
    }
}

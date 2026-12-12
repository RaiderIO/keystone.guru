<?php

namespace App\Http\Requests\Traits;

use App\Models\Dungeon;
use App\Models\Mapping\MappingVersion;
use App\Service\View\RequestViewContextInterface;
use Illuminate\Http\Request;
use Illuminate\Validation\Validator;
use LogicException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The admin combat log route pages show one mapping version of the dungeon in context: the one in the query string,
 * or else the dungeon's current one. A dungeon without a current mapping version, or a mapping version of another
 * dungeon, is not found. A dungeon_id other than the one in context is left to the controller, which redirects.
 *
 * @mixin Request
 */
trait ResolvesCombatLogRouteMappingVersion
{
    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || $this->isForOtherDungeon()) {
                    return;
                }

                $mappingVersion = $this->findMappingVersion();
                if ($mappingVersion === null || $mappingVersion->dungeon_id !== $this->getDungeon()->id) {
                    throw new NotFoundHttpException();
                }
            },
        ];
    }

    public function getDungeon(): Dungeon
    {
        return once(static fn(): Dungeon => app(RequestViewContextInterface::class)->getCurrentDungeonContext());
    }

    /**
     * Whether the URL names a dungeon other than the one in context.
     */
    public function isForOtherDungeon(): bool
    {
        return $this->has('dungeon_id') && (int)$this->input('dungeon_id') !== $this->getDungeon()->id;
    }

    /**
     * The mapping version the page shows. Only valid when the request is not for another dungeon.
     */
    public function getMappingVersion(): MappingVersion
    {
        return $this->findMappingVersion() ?? throw new LogicException('after() lets no request through without a mapping version');
    }

    private function findMappingVersion(): ?MappingVersion
    {
        return once(function (): ?MappingVersion {
            $mappingVersionId = $this->input('mapping_version_id');

            if ($mappingVersionId === null || $mappingVersionId === '') {
                return $this->getDungeon()->getCurrentMappingVersion(
                    app(RequestViewContextInterface::class)->getCurrentUserGameVersion(),
                    $this->user(),
                );
            }

            return MappingVersion::query()->findOrFail((int)$mappingVersionId);
        });
    }
}

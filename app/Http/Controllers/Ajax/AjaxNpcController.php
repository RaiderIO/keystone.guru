<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Logic\Datatables\ColumnHandler\Compendium\DungeonColumnHandler;
use App\Logic\Datatables\ColumnHandler\Npc\IdColumnHandler;
use App\Logic\Datatables\ColumnHandler\Npc\NameColumnHandler;
use App\Logic\Datatables\NpcsDatatablesHandler;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use Exception;
use Illuminate\Http\Request;

class AjaxNpcController extends Controller
{
    /**
     * @return array<string, mixed>
     *
     * @throws Exception
     */
    public function get(Request $request, NpcRepositoryInterface $npcRepository): array
    {
        $npcs = $npcRepository->getAdminListBuilder(app()->getLocale());

        $datatablesHandler = (new NpcsDatatablesHandler($request));

        return $datatablesHandler->setBuilder($npcs)
            ->addColumnHandler([
                new IdColumnHandler($datatablesHandler),
                new NameColumnHandler($datatablesHandler),
                new DungeonColumnHandler($datatablesHandler, NpcRepositoryInterface::ADMIN_LIST_DUNGEON_NAME_EXPRESSION),
            ])
            ->applyRequestToBuilder()
            ->getResult();
    }
}

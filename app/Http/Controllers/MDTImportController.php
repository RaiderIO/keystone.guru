<?php

/** @noinspection PhpVoidFunctionResultUsedInspection */

namespace App\Http\Controllers;

use App\Http\Requests\MDT\ImportStringFormRequest;
use App\Logic\MDT\Exception\CliWeakaurasParserNotFoundException;
use App\Logic\MDT\Exception\InvalidMDTStringException;
use App\Logic\MDT\Exception\MDTStringParseException;
use App\Logic\MDT\Exception\MDTStringPasteDefectException;
use App\Logic\MDT\IO\MDTStringFormat;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Service\MDT\MDTImportStringServiceInterface;
use App\Service\MDT\Models\ImportStringDetails;
use Exception;
use Illuminate\Contracts\View\Factory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Teapot\StatusCode;
use Throwable;

class MDTImportController extends Controller
{
    /**
     * Returns some details about the passed string.
     *
     * @return ImportStringDetails|never-returns
     *
     * @throws Throwable
     */
    public function details(
        ImportStringFormRequest         $request,
        MDTImportStringServiceInterface $mdtImportStringService,
    ) {
        $validated = $request->validated();
        $string    = $validated['import_string'];

        try {
            $warnings = collect();
            $errors   = collect();

            return $mdtImportStringService->setEncodedString($string)
                ->getDetails(
                    $warnings,
                    $errors,
                    GameServerRegion::getUserOrDefaultRegion($request->user()),
                    GameVersion::getUserOrDefaultGameVersion($request->user()),
                );
        } catch (MDTStringPasteDefectException $mdtStringPasteDefectException) {
            return abort(StatusCode::BAD_REQUEST, $mdtStringPasteDefectException->getMessage());
        } catch (MDTStringParseException) {
            return abort(StatusCode::BAD_REQUEST, __('controller.mdtimport.error.mdt_string_parsing_failed'));
        } catch (InvalidMDTStringException) {
            return abort(StatusCode::BAD_REQUEST, __('controller.mdtimport.error.mdt_string_format_not_recognized'));
        } catch (CliWeakaurasParserNotFoundException) {
            return abort(StatusCode::BAD_REQUEST, __('controller.mdtimport.error.cli_weakauras_parser_not_found'));
        } catch (Exception $ex) {
            // Different message based on our deployment settings
            if (config('app.debug')) {
                $message = sprintf(__('controller.mdtimport.error.invalid_mdt_string_exception'), $ex->getMessage());
            } else {
                $message = __('controller.admintools.error.invalid_mdt_string');
            }

            return abort(StatusCode::BAD_REQUEST, $message);
        } catch (Throwable $error) {
            Log::error($error->getMessage());

            if ($error->getMessage() === "Class 'Lua' not found") {
                return abort(StatusCode::INTERNAL_SERVER_ERROR, __('controller.mdtimport.error.mdt_importer_not_configured_properly'));
            }

            throw $error;
        }
    }

    /**
     * @return Factory|View|RedirectResponse|void
     *
     * @throws Throwable
     */
    public function import(
        ImportStringFormRequest         $request,
        MDTImportStringServiceInterface $mdtImportStringService,
    ) {
        $user = Auth::user();

        $validated = $request->validated();

        // If you're logged in, we will use the sandbox setting. Otherwise, we will ignore it and return true
        $sandbox = Auth::check() ? ($validated['mdt_import_sandbox'] ?? false) : true;

        if ($sandbox || Gate::allows('create', DungeonRoute::class)) {
            $string = $validated['import_string'];

            try {
                $dungeonRoute = $mdtImportStringService->setEncodedString($string)
                    ->getDungeonRoute(
                        collect(),
                        collect(),
                        $sandbox,
                        true,
                        $validated['assign_notes_to_pulls'] ?? false,
                        $validated['import_as_this_week'] ?? false,
                        $user,
                        GameServerRegion::getUserOrDefaultRegion($user),
                        GameVersion::getUserOrDefaultGameVersion($user),
                    );

                // Ensure team_id is set. -1 is the "no team" sentinel the import form's select
                // submits, and team_id is a signed column that would otherwise store it verbatim
                if (!$sandbox) {
                    $teamId = (int)($validated['team_id'] ?? 0);

                    $dungeonRoute->team_id = $teamId > 0 ? $teamId : null;
                    $dungeonRoute->save();
                }
            } catch (MDTStringPasteDefectException $mdtStringPasteDefectException) {
                return abort(StatusCode::BAD_REQUEST, $mdtStringPasteDefectException->getMessage());
            } catch (MDTStringParseException) {
                return abort(StatusCode::BAD_REQUEST, __('controller.mdtimport.error.mdt_string_parsing_failed'));
            } catch (InvalidMDTStringException) {
                return abort(StatusCode::BAD_REQUEST, __('controller.mdtimport.error.mdt_string_format_not_recognized'));
            } catch (Exception $ex) {
                // We're not interested if the string was 100% not an MDT string - it will never work then
                if (MDTStringFormat::isValid($string)) {
                    report($ex);
                }

                // Makes it easier to debug
                if (config('app.debug')) {
                    throw $ex;
                } else {
                    Log::error($ex->getMessage());

                    return abort(StatusCode::BAD_REQUEST, __('controller.mdtimport.error.invalid_mdt_string'));
                }
            } catch (Throwable $error) {
                if ($error->getMessage() === "Class 'Lua' not found") {
                    return abort(StatusCode::INTERNAL_SERVER_ERROR, __('controller.mdtimport.error.mdt_importer_not_configured_properly'));
                }

                throw $error;
            }

            $result = redirect()->route('dungeonroute.edit', [
                'dungeon'      => $dungeonRoute->dungeon,
                'dungeonroute' => $dungeonRoute,
                'title'        => $dungeonRoute->getTitleSlug(),
            ]);
        } else {
            $result = view('dungeonroute.limitreached');
        }

        return $result;
    }
}

<?php

namespace App\Http\Controllers\AdminTools;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

class AdminToolsArtisanCommandsController extends Controller
{
    /** @var list<string> */
    protected const array ALLOWED_COMMANDS = [];

    public function run(Request $request): JsonResponse
    {
        $command = (string)$request->input('command');
        $options = (array)$request->input('options', []);

        if (!in_array($command, static::ALLOWED_COMMANDS, true)) {
            return response()->json(['error' => sprintf('Command "%s" is not allowed.', $command)], 422);
        }

        Artisan::call($command, $options);

        return response()->json([
            'exit_code' => 0,
            'output'    => Artisan::output(),
        ]);
    }
}

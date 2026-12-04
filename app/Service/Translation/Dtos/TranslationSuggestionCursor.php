<?php

namespace App\Service\Translation\Dtos;

use Illuminate\Support\Facades\File;
use InvalidArgumentException;

/**
 * The last translation suggestion `translation:pullsuggestions` pulled, and where it pulled it from. Suggestion ids
 * belong to one deployment's database, so the cursor only means something on the deployment that issued them.
 */
final readonly class TranslationSuggestionCursor
{
    public function __construct(
        /** The `app.type` the exporting deployment reported: production, staging, local. */
        public string $deployment,
        public string $project,
        public int    $id,
    ) {
    }

    public function write(string $path): void
    {
        File::put($path, sprintf("%s\n", json_encode([
            'deployment' => $this->deployment,
            'project'    => $this->project,
            'id'         => $this->id,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)));
    }

    /**
     * @return self|null Null when there is no cursor file, i.e. nothing was pulled yet.
     *
     * @throws InvalidArgumentException When the file does not hold a cursor.
     */
    public static function read(string $path): ?self
    {
        if (!File::exists($path)) {
            return null;
        }

        $cursor = json_decode(File::get($path), true);
        if (!is_array($cursor) ||
            !is_string($cursor['deployment'] ?? null) || $cursor['deployment'] === '' ||
            !is_string($cursor['project'] ?? null) || $cursor['project'] === '' ||
            !is_int($cursor['id'] ?? null) || $cursor['id'] <= 0) {
            throw new InvalidArgumentException(sprintf('%s does not hold a translation suggestion cursor', $path));
        }

        return new self($cursor['deployment'], $cursor['project'], $cursor['id']);
    }
}

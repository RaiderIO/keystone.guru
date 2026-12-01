<?php

namespace Database\Factories\Translation;

use App\Models\Translation\TranslationSuggestion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TranslationSuggestion>
 */
class TranslationSuggestionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project'    => config('keystoneguru.translations.project'),
            'locale'     => 'de_DE',
            'key'        => 'view_common.layout.footer.developer',
            'source'     => 'Developer',
            'suggestion' => 'Entwickler',
            'user_id'    => User::factory(),
        ];
    }
}

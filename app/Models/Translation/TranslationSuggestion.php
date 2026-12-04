<?php

namespace App\Models\Translation;

use App\Models\User;
use Database\Factories\Translation\TranslationSuggestionFactory;
use Eloquent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A translation a user proposed for one string. Suggestions are only staged here: nothing the site renders reads
 * them, they reach the lang files through a pull into a checkout and a reviewed pull request.
 *
 * @property int    $id
 * @property string $project    Which site's strings this is about
 * @property string $locale     The human locale the suggestion is for, e.g. de_DE
 * @property string $key        Full translation key, e.g. view_common.layout.footer.developer
 * @property string $source     The English text the user translated, as it was at submission
 * @property string $suggestion
 * @property int    $user_id
 *
 * @property Carbon $created_at
 * @property Carbon $updated_at
 *
 * @property User|null $user Null once the author's account is deleted
 *
 * @mixin Eloquent
 */
class TranslationSuggestion extends Model
{
    /** @use HasFactory<TranslationSuggestionFactory> */
    use HasFactory;

    protected $fillable = [
        'project',
        'locale',
        'key',
        'source',
        'suggestion',
        'user_id',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

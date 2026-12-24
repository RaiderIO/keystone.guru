<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Service\Discord\DiscordApiServiceInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class GithubWebhookController extends Controller
{
    public function github(Request $request, DiscordApiServiceInterface $discordApiService): Response
    {
        $commits = $request->get('commits');
        $ref     = $request->get('ref');
        $branch  = str_replace('refs/heads/', '', (string)$ref);

        // Branches carrying automated, non-code pushes we never announce in Discord: 'mapping' is
        // automatically managed (duplicate noise), and 'verification-screenshots' is the orphan
        // branch the headless-browser-verify tooling pushes PR screenshots to.
        $ignoredBranches = ['mapping', 'verification-screenshots'];

        if (!in_array($branch, $ignoredBranches, true)) {
            $embeds = [];

            // https://discord.com/developers/docs/resources/channel#embed-object-embed-limits
            $totalCharacterCount      = 0;
            $totalEmbedCharacterLimit = 5950;

            // https://discord.com/developers/docs/resources/message#embed-object
            $maxEmbedsPerMessage      = 10;
            $maxTitleCharacters       = 256;
            $maxDescriptionCharacters = 4096;

            foreach ($commits as $commit) {
                // Skip system commits (such as merge branch X into Y)
                if (($commit['committer']['name'] === 'Github' && $commit['committer']['email'] === 'noreply@github.com') ||
                    // Skip commits that have originally be done on another branch
                    !$commit['distinct'] ||
                    // Skip merge commits
                    str_starts_with((string)$commit['message'], 'Merge remote-tracking branch')
                ) {
                    continue;
                }

                $remainingBudget = $totalEmbedCharacterLimit - $totalCharacterCount;

                if ($remainingBudget <= 0 || count($embeds) >= $maxEmbedsPerMessage) {
                    break;
                }

                $lines = preg_split('/\R/', (string)$commit['message']) ?: [];

                $title = mb_substr(
                    sprintf('%s: %s', $branch, array_shift($lines) ?? ''),
                    0,
                    min($maxTitleCharacters, $remainingBudget),
                );
                $totalCharacterCount += mb_strlen($title);
                $remainingBudget = $totalEmbedCharacterLimit - $totalCharacterCount;

                $commitDescription = mb_substr(trim(view('app.commit.commit', [
                    'commit' => $commit,
                    'lines'  => $lines,
                ])->render()), 0, min($maxDescriptionCharacters, max(0, $remainingBudget)));

                $totalCharacterCount += mb_strlen($commitDescription);

                $embeds[] = [
                    'title'       => $title,
                    'description' => $commitDescription,
                    'url'         => $commit['url'],
                ];

                $remainingBudget = $totalEmbedCharacterLimit - $totalCharacterCount;

                if (!empty($commit['added']) && $remainingBudget > 0 && count($embeds) < $maxEmbedsPerMessage) {
                    $addedDescription = mb_substr(trim(view('app.commit.added', [
                        'added' => $commit['added'],
                    ])->render()), 0, min($maxDescriptionCharacters, $remainingBudget));
                    $totalCharacterCount += mb_strlen($addedDescription);

                    $embeds[] = [
                        'color' => 2328118,
                        // #238636
                        'description' => $addedDescription,
                    ];

                    $remainingBudget = $totalEmbedCharacterLimit - $totalCharacterCount;
                }

                if (!empty($commit['modified']) && $remainingBudget > 0 && count($embeds) < $maxEmbedsPerMessage) {
                    $modifiedDescription = mb_substr(trim(view('app.commit.modified', [
                        'modified' => $commit['modified'],
                    ])->render()), 0, min($maxDescriptionCharacters, $remainingBudget));
                    $totalCharacterCount += mb_strlen($modifiedDescription);

                    $embeds[] = [
                        'color' => 25284,
                        // #0062C4
                        'description' => $modifiedDescription,
                    ];

                    $remainingBudget = $totalEmbedCharacterLimit - $totalCharacterCount;
                }

                if (!empty($commit['removed']) && $remainingBudget > 0 && count($embeds) < $maxEmbedsPerMessage) {
                    $removedDescription = mb_substr(trim(view('app.commit.removed', [
                        'removed' => $commit['removed'],
                    ])->render()), 0, min($maxDescriptionCharacters, $remainingBudget));
                    $totalCharacterCount += mb_strlen($removedDescription);

                    $embeds[] = [
                        'color' => 14300723,
                        // #DA3633
                        'description' => $removedDescription,
                    ];
                }

                $lastKey                       = array_key_last($embeds);
                $embeds[$lastKey]['timestamp'] = $commit['timestamp'];
            }

            // Only send a message if we found a commit that was worthy of mentioning
            if (!empty($embeds)) {
                // Add footer to the last embed
                $lastKey                    = array_key_last($embeds);
                $embeds[$lastKey]['footer'] = [
                    'icon_url' => ksgAssetImage('external/discord/footer_image.png'),
                    'text'     => 'Keystone.guru Discord Bot',
                ];

                // GitHub only needs to know that the push was received; the service logs a post Discord did not accept
                $discordApiService->sendEmbeds((string)config('keystoneguru.webhook.github.url'), $embeds);
            }
        }

        return response()->noContent();
    }
}

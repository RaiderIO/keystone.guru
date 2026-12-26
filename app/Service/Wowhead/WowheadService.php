<?php

namespace App\Service\Wowhead;

use App\Models\GameVersion\GameVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcClassification;
use App\Models\Npc\NpcType;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellCategory;
use App\Models\Spell\SpellCooldownGroup;
use App\Models\Spell\SpellDispelType;
use App\Models\Spell\SpellMechanic;
use App\Models\Spell\SpellSchool;
use App\Service\Traits\Curl;
use App\Service\Wowhead\Dtos\NpcDataResult;
use App\Service\Wowhead\Dtos\SpellDataResult;
use App\Service\Wowhead\Exceptions\WowheadRequestRefusedException;
use App\Service\Wowhead\Logging\WowheadServiceLoggingInterface;
use Carbon\CarbonInterval;
use Illuminate\Support\Str;
use PHPHtmlParser\Dom;
use PHPHtmlParser\Exceptions\ChildNotFoundException;
use PHPHtmlParser\Exceptions\CircularException;
use PHPHtmlParser\Exceptions\ContentLengthException;
use PHPHtmlParser\Exceptions\LogicalException;
use PHPHtmlParser\Exceptions\NotLoadedException;
use PHPHtmlParser\Exceptions\StrictException;
use RuntimeException;

class WowheadService implements WowheadServiceInterface
{
    use Curl;

    private const string ICON_URL_FORMAT = 'https://wow.zamimg.com/images/wow/icons/large/%s';

    /** Wowhead's own tooltip endpoint, which answers with the rendered description as html. */
    private const string SPELL_TOOLTIP_URL = 'https://nether.wowhead.com/tooltip/spell/%d?dataEnv=1&locale=0';

    private const string IDENTIFYING_TOKEN_HEALTH     = '$(document).ready(function(){$(".infobox li").last().after("<li><div><span class=\"tip\" onmouseover=\"WH.Tooltip.showAtCursor(event, ';
    private const string IDENTIFYING_TOKEN_DISPLAY_ID = 'linksButton.dataset.displayId =';
    private const string IDENTIFYING_REGEX_NPC_DATA   = '/g_npcs\[%d],\s*(\{.*?})\);/';

    /** Wowhead's `classification` field on an NPC; `boss` is a separate flag that wins over it. */
    private const array WOWHEAD_CLASSIFICATIONS = [
        0 => NpcClassification::NPC_CLASSIFICATION_NORMAL,
        1 => NpcClassification::NPC_CLASSIFICATION_ELITE,
        2 => NpcClassification::NPC_CLASSIFICATION_RARE,
        3 => NpcClassification::NPC_CLASSIFICATION_BOSS,
        4 => NpcClassification::NPC_CLASSIFICATION_RARE,
    ];

    /** WoW's CreatureType ids, which Wowhead's `type` field carries. */
    private const array WOWHEAD_CREATURE_TYPES = [
        1  => NpcType::BEAST,
        2  => NpcType::DRAGONKIN,
        3  => NpcType::DEMON,
        4  => NpcType::ELEMENTAL,
        5  => NpcType::GIANT,
        6  => NpcType::UNDEAD,
        7  => NpcType::HUMANOID,
        8  => NpcType::CRITTER,
        9  => NpcType::MECHANICAL,
        10 => NpcType::NOT_SPECIFIED,
        11 => NpcType::TOTEM,
        15 => NpcType::ABERRATION,
    ];

    private const string IDENTIFYING_TOKEN_SPELL_DOES_NOT_EXIST    = 'Spell #%d doesn\'t exist. It may have been removed from the game.';
    private const string IDENTIFYING_TOKEN_SPELL_NAME              = '<meta property="og:title" content=';
    private const string IDENTIFYING_TOKEN_SPELL_ICON_NAME         = '#images/wow/icons/large/(.*)\.jpg#';
    private const string IDENTIFYING_REGEX_SPELL_ICON_NAME_CLASSIC = '/Icon\.create\("([^"]+)"/';
    private const string IDENTIFYING_REGEX_SPELL_CATEGORY          = '/WH\.Gatherer\.addData\(13,\s*1,\s*\{[^}]*"name_enus":"([^"]+)"}/';
    private const string IDENTIFYING_TOKEN_SPELL_MECHANIC          = '<th>Mechanic</th>';
    private const string IDENTIFYING_TOKEN_SPELL_SCHOOL            = '<th>School</th>';
    private const string IDENTIFYING_TOKEN_SPELL_DISPEL_TYPE       = '<th>Dispel type</th>';
    private const string IDENTIFYING_TOKEN_SPELL_CAST_TIME         = '<th>Cast time</th>';
    private const string IDENTIFYING_TOKEN_SPELL_DURATION          = '<th>Duration</th>';

    public function __construct(
        private readonly WowheadServiceLoggingInterface $log,
    ) {
    }

    public function getNpcHealth(GameVersion $gameVersion, Npc $npc): ?int
    {
        $response = $this->getNpcPageHtml($gameVersion, $npc);

        // Hacky shit to scrape it
        $health = null;
        $lines  = explode(PHP_EOL, $response);
        foreach ($lines as $line) {
            $line = trim($line);

            if (!str_contains($line, self::IDENTIFYING_TOKEN_HEALTH)) {
                continue;
            }

            // Extract the html we want to parse
            /** @noinspection HtmlUnknownAttribute */
            $html = sprintf('<table %s</table>', $this->getStringBetween($line, '<table', '</table>'));

            // Find the health value from this little html

            $dom = new Dom();

            try {
                $dom->loadStr($html);
                $tds = $dom->getElementsbyTag('td');

                $grabNext = false;

                foreach ($tds as $td) {
                    if ($td->innerHtml === 'Normal&nbsp;&nbsp;') {
                        $grabNext = true;
                    } elseif ($grabNext) {
                        $possibleHealth = (int)str_replace(',', '', (string)$td->innerHtml);
                        if ($possibleHealth > 0) {
                            $health = $possibleHealth;
                            break;
                        }
                    }
                }
            } catch (ChildNotFoundException|StrictException|LogicalException|ContentLengthException|CircularException|NotLoadedException $ex) {
                $this->log->getNpcHealthHtmlParsingException(ex: $ex);
            }
        }

        return $health;
    }

    public function downloadMissingSpellIcons(): bool
    {
        $result = true;

        $this->log->downloadMissingSpellIconsStart();

        try {
            $targetFolder = realpath(base_path('../keystone.guru.assets/images/spells'));
            if ($targetFolder === false) {
                throw new RuntimeException('Unable to resolve the spell icons folder');
            }
            Spell::whereNot('icon_name', '')->each(function (Spell $spell) use (&$result, $targetFolder) {
                $targetFile = sprintf('%s/%s.jpg', $targetFolder, $spell->icon_name);

                // Not missing = we continue
                if (file_exists($targetFile)) {
                    return true;
                }

                $result = $result && $this->downloadSpellIcon($spell, $targetFolder);

                // Don't DDOS
                $this->sleep();

                return true;
            }, 1000);
        } finally {
            $this->log->downloadMissingSpellIconsEnd();
        }

        return $result;
    }

    public function downloadSpellIcon(Spell $spell, string $targetFolder): bool
    {
        return $this->downloadIcon($spell->icon_name, $targetFolder);
    }

    /**
     * Downloads an icon by its file name off `wow.zamimg.com` - Wowhead's asset CDN, NOT wowhead.com.
     *
     * Worth stating explicitly because the two behave differently for us: the CDN serves us normally, while
     * wowhead.com's pages answer 403 to {@see \App\Service\Traits\Curl}'s spoofed Chrome user agent. So an
     * icon can always be fetched given its file name - but the name itself cannot be scraped off Wowhead, and
     * is resolved from a texture FileDataID via wago.tools' ManifestInterfaceData DB2 instead (#3993).
     */
    public function downloadIcon(string $iconName, string $targetFolder): bool
    {
        $fileName       = sprintf('%s.jpg', $iconName);
        $targetFilePath = sprintf('%s/%s', $targetFolder, $fileName);

        $result = $this->curlSaveToFile(
            sprintf(self::ICON_URL_FORMAT, $fileName),
            $targetFilePath,
        );

        $this->log->downloadSpellIconDownloadResult(targetFilePath: $targetFilePath, result: $result);

        return $result;
    }

    public function getNpcDisplayId(GameVersion $gameVersion, Npc $npc, ?string $html = null): ?int
    {
        return $this->parseNpcDisplayId($html ?? $this->getNpcPageHtml($gameVersion, $npc));
    }

    public function getNpcData(int $npcId, string $html): ?NpcDataResult
    {
        if (!preg_match(sprintf(self::IDENTIFYING_REGEX_NPC_DATA, $npcId), $html, $matches)) {
            $this->log->getNpcDataNotFound(npcId: $npcId);

            return null;
        }

        $data = json_decode($matches[1], true);
        if (!is_array($data) || !is_string($data['name'] ?? null) || $data['name'] === '') {
            $this->log->getNpcDataInvalidJson(npcId: $npcId, json: $matches[1]);

            return null;
        }

        $classificationKey = ($data['boss'] ?? 0) === 1 ?
            NpcClassification::NPC_CLASSIFICATION_BOSS :
            self::WOWHEAD_CLASSIFICATIONS[$data['classification'] ?? 1] ?? NpcClassification::NPC_CLASSIFICATION_ELITE;

        return new NpcDataResult(
            $npcId,
            $data['name'],
            $this->parseNpcDisplayId($html),
            $classificationKey,
            self::WOWHEAD_CREATURE_TYPES[$data['type'] ?? 0] ?? NpcType::UNCATEGORIZED,
            array_values(array_map(intval(...), $data['location'] ?? [])),
        );
    }

    public function getSpellData(GameVersion $gameVersion, int $spellId, ?string $html = null): ?SpellDataResult
    {
        $response = $html ?? $this->getSpellPageHtml($gameVersion, $spellId);

        // More hacky shit to scrape data we need
        $mechanic      = null;
        $category      = SpellCategory::Unknown->value;
        $cooldownGroup = SpellCooldownGroup::Unknown->translationKey(); // I can't find info on this on Wowhead?
        $dispelType    = '';
        $iconName      = '';
        $name          = '';
        $schoolsMask   = 0;
        $castTime      = null;
        $duration      = null;

        // When set to true, the next line will contain the school.
        $categoryFound = $spellIconFound = $mechanicFound = $schoolFound = $dispelTypeFound = $castTimeFound = $durationFound = false;
        $mechanicSet   = $schoolSet = $dispelTypeSet = $castTimeSet = $durationSet = false;

        $lines = explode(PHP_EOL, $response);
        foreach ($lines as $line) {
            $line = trim($line);

            // Check if the spell was removed
            if (str_contains($line, sprintf(self::IDENTIFYING_TOKEN_SPELL_DOES_NOT_EXIST, $spellId))) {
                $this->log->getSpellDataSpellDoesNotExist(gameVersion: $gameVersion->key, spellId: $spellId);

                // Like, we're done, don't return anything
                return null;
            } // Spell icon name
            elseif (!$spellIconFound && preg_match(self::IDENTIFYING_TOKEN_SPELL_ICON_NAME, $line, $matches)) {
                // <meta property="twitter:image" content="https://wow.zamimg.com/images/wow/icons/large/inv_enchant_voidsphere.jpg">
                $iconName       = $matches[1];
                $spellIconFound = true;
            } elseif ($gameVersion->key === GameVersion::GAME_VERSION_CLASSIC_ERA &&
                preg_match(self::IDENTIFYING_REGEX_SPELL_ICON_NAME_CLASSIC, $line, $matches)) {
                $iconName = $matches[1];
            } elseif (!$categoryFound && preg_match(self::IDENTIFYING_REGEX_SPELL_CATEGORY, $line, $matches)) {
                $category      = Str::slug($matches[1], '_');
                $categoryFound = true;
            } // Mechanic
            elseif (str_contains($line, self::IDENTIFYING_TOKEN_SPELL_MECHANIC)) {
                $mechanicFound = true;
            } // Triggered on the next line
            elseif ($mechanicFound) {
                $mechanic = str_replace([
                    '<td>',
                    '</td>',
                ], '', $line);
                if (str_contains($mechanic, 'n/a')) {
                    $mechanic = null;
                } else {
                    $mechanic = SpellMechanic::translationKeyFor(Str::slug($mechanic));
                }
                $mechanicFound = false;
                $mechanicSet   = true;
            } // Spell name
            elseif (str_contains($line, self::IDENTIFYING_TOKEN_SPELL_NAME)) {
                $name = html_entity_decode(
                    str_replace([
                        self::IDENTIFYING_TOKEN_SPELL_NAME,
                        '"',
                        '>',
                    ], '', $line),
                    ENT_QUOTES | ENT_XML1,
                );
            } // Spell school
            elseif (str_contains($line, self::IDENTIFYING_TOKEN_SPELL_SCHOOL)) {
                $schoolFound = true;
            } // Triggered on the next line
            elseif ($schoolFound) {
                $schoolsStr = str_replace([
                    '<td>',
                    '</td>',
                ], '', $line);
                $schools = explode(', ', $schoolsStr);

                $allSchoolsFlipped = array_flip(SpellSchool::slugsByBit());
                foreach ($schools as $school) {
                    $schoolLower = strtolower($school);
                    if (isset($allSchoolsFlipped[$schoolLower])) {
                        $schoolsMask |= $allSchoolsFlipped[$schoolLower];
                    } else {
                        $this->log->getSpellDataSpellSchoolNotFound(schoolsStr: $schoolsStr, school: $school);
                    }
                }
                $schoolFound = false;
                $schoolSet   = true;
            } // Spell dispel type
            elseif (str_contains($line, self::IDENTIFYING_TOKEN_SPELL_DISPEL_TYPE)) {
                $dispelTypeFound = true;
            } // Triggered on the next line
            elseif ($dispelTypeFound) {
                $dispelType = str_replace([
                    '<td>',
                    '</td>',
                ], '', $line);
                $dispelTypeLower = strtolower($dispelType);
                if (str_contains($dispelTypeLower, 'n/a')) {
                    $dispelType = SpellDispelType::NotAvailable->value;
                } elseif (in_array($dispelTypeLower, SpellDispelType::values())) {
                    $dispelType = $dispelTypeLower;
                } else {
                    $this->log->getSpellDataSpellDispelTypeNotFound(dispelType: $dispelType);

                    $dispelType = SpellDispelType::Unknown->value;
                }
                $dispelType      = SpellDispelType::from($dispelType)->translationKey();
                $dispelTypeFound = false;
                $dispelTypeSet   = true;
            } // Cast time
            elseif (str_contains($line, self::IDENTIFYING_TOKEN_SPELL_CAST_TIME)) {
                $castTimeFound = true;
            } // Triggered on the next line
            elseif ($castTimeFound) {
                $castTime = str_replace([
                    '<td>',
                    '</td>',
                ], '', $line);
                if (str_contains($castTime, 'n/a')) {
                    $castTime = null;
                } elseif (str_contains($castTime, 'Instant')) {
                    $castTime = 0;
                } else {
                    $castTime = (int)CarbonInterval::fromString($castTime)->totalMilliseconds;
                }
                $castTimeFound = false;
                $castTimeSet   = true;
            } // Duration
            elseif (str_contains($line, self::IDENTIFYING_TOKEN_SPELL_DURATION)) {
                $durationFound = true;
            } // Triggered on the next line
            elseif ($durationFound) {
                /** @noinspection HtmlDeprecatedAttribute */
                $duration = str_replace([
                    '<td width="100%">',
                    '</td>',
                ], '', $line);
                if (str_contains($duration, 'n/a')) {
                    $duration = null;
                } else {
                    $duration = (int)CarbonInterval::fromString($duration)->totalMilliseconds;
                }
                $durationFound = false;
                $durationSet   = true;
            }
        }

        if (!$mechanicSet || !$schoolSet || !$dispelTypeSet || !$castTimeSet || !$durationSet) {
            $this->log->getSpellDataDataNotSet(mechanicSet: $mechanicSet, schoolSet: $schoolSet, dispelTypeSet: $dispelTypeSet, castTimeSet: $castTimeSet, durationSet: $durationSet);
        }

        return new SpellDataResult(
            $spellId,
            $mechanic,
            SpellCategory::translationKeyFor($category),
            $cooldownGroup,
            $dispelType,
            $iconName,
            $name,
            $schoolsMask,
            $castTime,
            $duration,
        );
    }

    public function sleep(int $seconds = 1): void
    {
        sleep($seconds);
    }

    public function getNpcPageHtml(GameVersion $gameVersion, Npc $npc): string
    {
        return $this->getNpcPageHtmlByNpcId($gameVersion, $npc->id, $npc->name);
    }

    public function getNpcPageHtmlByNpcId(GameVersion $gameVersion, int $npcId, string $npcName): string
    {
        $wowheadDomain = GameVersion::getWowheadDomain($gameVersion->id)
            ?? ($gameVersion->key === GameVersion::GAME_VERSION_RETAIL ? null : $gameVersion->key);

        return $this->curlGet(
            sprintf(
                'https://wowhead.com/%snpc=%s/%s',
                $wowheadDomain === null ? '' : $wowheadDomain . '/',
                $npcId,
                Str::slug($npcName),
            ),
        );
    }

    public function getSpellTooltipText(int $spellId): ?string
    {
        $response = $this->curlGetResponse(sprintf(self::SPELL_TOOLTIP_URL, $spellId));

        if ($response['body'] === false) {
            throw new RuntimeException(sprintf('Unable to fetch the tooltip of spell %d', $spellId));
        }

        $data = json_decode($response['body'], true);

        // Every regular answer is JSON, one about a spell Wowhead does not know included; a captcha page is not
        if (in_array($response['httpCode'], [403, 429], true) || !is_array($data)) {
            throw new WowheadRequestRefusedException(sprintf('Wowhead refused the tooltip of spell %d (HTTP %d)', $spellId, $response['httpCode']));
        }

        $tooltip = $data['tooltip'] ?? null;

        if (!is_string($tooltip)) {
            $this->log->getSpellTooltipTextInvalidResponse(spellId: $spellId);

            return null;
        }

        // The tooltip is a small block of html; everything we want out of it is the text
        return trim(html_entity_decode(preg_replace('/<[^>]+>/', ' ', $tooltip) ?? ''));
    }

    public function getSpellPageHtml(GameVersion $gameVersion, int $spellId): string
    {
        return $this->curlGet(
            Spell::getWowheadLink($gameVersion->id, $spellId),
        );
    }

    private function parseNpcDisplayId(string $html): ?int
    {
        foreach (explode(PHP_EOL, $html) as $line) {
            $line = trim($line);

            if (str_contains($line, self::IDENTIFYING_TOKEN_DISPLAY_ID)) {
                return (int)str_replace(self::IDENTIFYING_TOKEN_DISPLAY_ID, '', $line);
            }
        }

        return null;
    }

    private function getStringBetween(string $string, string $start, string $end): string
    {
        $string = ' ' . $string;
        $ini    = strpos($string, $start);
        if ($ini == 0) {
            return '';
        }

        $ini += strlen($start);
        $len = strpos($string, $end, $ini) - $ini;

        return substr($string, $ini, $len);
    }
}

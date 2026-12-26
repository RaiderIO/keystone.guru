<?php

namespace App\Service\MDT;

use Symfony\Component\Finder\Finder;

class MDTNpcSpellService implements MDTNpcSpellServiceInterface
{
    private const string SPELL_LIST_REGEX = '/^    \["spells"\] = \{\n(.*?)^    \}/ms';

    private const string SPELL_ID_REGEX = '/^      \[(\d+)\] = /m';

    /**
     * {@inheritDoc}
     */
    public function getListedSpellIds(): array
    {
        // Read as text: App\Logic\MDT\Data\MDTDungeon only opens the dungeons the site can import from MDT, and MDT has more
        $spellIds = [];
        foreach (Finder::create()->files()->in(base_path('vendor/nnoggie'))->name('*.lua')->contains('["spells"]') as $file) {
            preg_match_all(self::SPELL_LIST_REGEX, str_replace("\r\n", "\n", $file->getContents()), $spellLists);
            foreach ($spellLists[1] as $spellList) {
                preg_match_all(self::SPELL_ID_REGEX, $spellList, $matches);
                foreach ($matches[1] as $spellId) {
                    $spellIds[(int)$spellId] = (int)$spellId;
                }
            }
        }

        return $spellIds;
    }
}

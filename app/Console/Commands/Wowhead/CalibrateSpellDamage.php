<?php

namespace App\Console\Commands\Wowhead;

use App\Service\Spell\Description\SpellDamageCalibrationServiceInterface;
use Illuminate\Console\Command;

class CalibrateSpellDamage extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'wowhead:calibratespelldamage
                            {--force : Measure every spell again, instead of a few per known multiplier}
                            {--spellId=* : Measure only these spells}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Measures what each spell\'s damage coefficients are multiplied by, against the numbers the game shows.';

    public function handle(SpellDamageCalibrationServiceInterface $spellDamageCalibrationService): int
    {
        $spellIds = array_map(intval(...), (array)$this->option('spellId'));

        $this->info('Measuring spell damage multipliers.');
        $this->comment('This reads one page per spell, so it takes a while - run it by hand after a patch, never on a schedule.');

        $progressBar = null;

        $result = $spellDamageCalibrationService->calibrate(
            (bool)$this->option('force'),
            $spellIds === [] ? null : $spellIds,
            function (int $handled, int $total) use (&$progressBar): void {
                $progressBar ??= $this->output->createProgressBar($total);
                $progressBar->setMaxSteps($total);
                $progressBar->setProgress($handled);
            },
        );

        $progressBar?->finish();
        $this->newLine();

        $this->info(sprintf(
            '%d measured for the first time, %d out of date and corrected, %d unchanged, %d not measurable and left as they were.',
            $result->measured,
            $result->corrected,
            $result->unchanged,
            count($result->unmeasured),
        ));

        if ($result->unmeasured !== []) {
            $this->warn(sprintf('Not measurable: %s', implode(', ', $result->unmeasured)));
        }

        if ($result->measured + $result->corrected > 0) {
            $this->comment('Run wagotools:importspelldescriptions to put the new numbers in the descriptions, then mapping:save to export both.');
        }

        if ($result->refused) {
            $this->error('Wowhead refused a request, so this stopped early. What was measured is stored; run it again later.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}

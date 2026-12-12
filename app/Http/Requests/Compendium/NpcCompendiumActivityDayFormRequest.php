<?php

namespace App\Http\Requests\Compendium;

use Exception;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * The compendium activity of one day, named by its Y-m-d date in the URL. A date that is not a real calendar day in
 * that exact format is not found.
 */
class NpcCompendiumActivityDayFormRequest extends FormRequest
{
    private const string DATE_FORMAT = 'Y-m-d';

    public function authorize(): Response
    {
        return $this->findDate() === null ? Response::denyAsNotFound() : Response::allow();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }

    public function getDate(): Carbon
    {
        return $this->findDate() ?? throw new LogicException('authorize() lets no request through without a date');
    }

    private function findDate(): ?Carbon
    {
        return once(function (): ?Carbon {
            $date = (string)$this->route('date');

            try {
                $carbon = Carbon::createFromFormat(self::DATE_FORMAT, $date);
            } catch (Exception) {
                return null;
            }

            // Carbon rolls a day that does not exist (2025-02-30) over into the next month
            return $carbon instanceof Carbon && $carbon->format(self::DATE_FORMAT) === $date ? $carbon : null;
        });
    }
}

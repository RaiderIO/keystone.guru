<?php

namespace App\Http\Requests\Api\V1\Telemetry;

use App\Http\Requests\Api\V1\APIFormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;
use Override;

/**
 * A day range over the recorded scheduled command runs; `to` is included.
 */
class APISchedulerCommandRunsRequest extends APIFormRequest
{
    public const string DATE_FORMAT = 'Y-m-d';

    /** How many days the range covers when `from` is not given, `to` included. */
    public const int DEFAULT_RANGE_DAYS = 7;

    /** Runs are pruned after `keystoneguru.telemetry.retention_days` (30), so a longer range only adds empty days. */
    public const int MAX_RANGE_DAYS = 31;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', sprintf('date_format:%s', self::DATE_FORMAT)],
            'to'   => ['nullable', sprintf('date_format:%s', self::DATE_FORMAT)],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['from', 'to'])) {
                    return;
                }

                $from = $this->getFrom();
                $to   = $this->getTo();

                if ($from->greaterThan($to)) {
                    $validator->errors()->add('from', __('validation.custom.scheduler_command_runs.from_after_to'));
                } elseif ($from->diffInDays($to) + 1 > self::MAX_RANGE_DAYS) {
                    $validator->errors()->add('to', __('validation.custom.scheduler_command_runs.range_too_long', ['max' => self::MAX_RANGE_DAYS]));
                }
            },
        ];
    }

    public function getFrom(): Carbon
    {
        return once(function (): Carbon {
            $from = $this->input('from');

            return $from === null
                ? $this->getTo()->subDays(self::DEFAULT_RANGE_DAYS - 1)
                : Carbon::parse((string)$from)->startOfDay();
        })->copy();
    }

    /**
     * The start of the last day in range.
     */
    public function getTo(): Carbon
    {
        return once(function (): Carbon {
            $to = $this->input('to');

            return $to === null
                ? Carbon::today()
                : Carbon::parse((string)$to)->startOfDay();
        })->copy();
    }

    /**
     * The exclusive upper bound for the query: the start of the day after `to`.
     */
    public function getToExclusive(): Carbon
    {
        return $this->getTo()->addDay();
    }

    #[Override]
    protected function getRequestDtoClass(): ?string
    {
        return null;
    }
}

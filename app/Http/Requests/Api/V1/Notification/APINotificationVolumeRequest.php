<?php

namespace App\Http\Requests\Api\V1\Notification;

use App\Http\Requests\Api\V1\APIFormRequest;
use App\Models\Notification\Enums\NotificationType;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Override;

class APINotificationVolumeRequest extends APIFormRequest
{
    public const string DATE_FORMAT = 'Y-m-d';

    /** How many days the range covers when `from` is not given, `to` included. */
    public const int DEFAULT_RANGE_DAYS = 30;

    /** How many days the range may cover at most, `from` and `to` included. */
    public const int MAX_RANGE_DAYS = 180;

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
            'type' => ['nullable', Rule::enum(NotificationType::class)],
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
                    $validator->errors()->add('from', __('validation.custom.notification_volume.from_after_to'));
                } elseif ($from->diffInDays($to) + 1 > self::MAX_RANGE_DAYS) {
                    $validator->errors()->add('to', __('validation.custom.notification_volume.range_too_long', ['max' => self::MAX_RANGE_DAYS]));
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

    public function getTo(): Carbon
    {
        return once(function (): Carbon {
            $to = $this->input('to');

            return $to === null
                ? Carbon::today()
                : Carbon::parse((string)$to)->startOfDay();
        })->copy();
    }

    public function getType(): ?NotificationType
    {
        $type = $this->validated('type');

        return $type === null ? null : NotificationType::from((string)$type);
    }

    #[Override]
    protected function getRequestDtoClass(): ?string
    {
        return null;
    }
}

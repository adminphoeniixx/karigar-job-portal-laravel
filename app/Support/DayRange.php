<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * The "from" and "to" days an admin picks above a list. They are Indian calendar
 * days with both ends included, while the database keeps UTC. Either may be blank,
 * and a day that does not exist counts as blank instead of breaking the page.
 */
final readonly class DayRange
{
    private function __construct(public ?string $from, public ?string $to) {}

    public static function fromRequest(Request $request): self
    {
        return new self(self::day($request->query('from')), self::day($request->query('to')));
    }

    /**
     * Keep the rows whose $column falls inside the range.
     */
    public function apply(Builder $query, string|Expression $column = 'created_at'): Builder
    {
        return $query
            ->when($this->from, fn (Builder $q, string $day) => $q->where($column, '>=', self::at($day)->startOfDay()->utc()))
            ->when($this->to, fn (Builder $q, string $day) => $q->where($column, '<=', self::at($day)->endOfDay()->utc()));
    }

    /**
     * @return array{from: string|null, to: string|null}
     */
    public function toArray(): array
    {
        return ['from' => $this->from, 'to' => $this->to];
    }

    private static function at(string $day): Carbon
    {
        return Carbon::parse($day, config('app.display_timezone'));
    }

    private static function day(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $match)) {
            return null;
        }

        return checkdate((int) $match[2], (int) $match[3], (int) $match[1]) ? $value : null;
    }
}

<?php

namespace App\Domain\Accounts;

use Carbon\CarbonImmutable;

/** The dates a report covers (whole days), and the same number of days just before for comparing. */
final readonly class Period
{
    public const CHOICES = ['this_month' => 'This month', 'last_month' => 'Last month', '7d' => 'Last 7 days', '30d' => 'Last 30 days', 'this_year' => 'This year', 'custom' => 'Choose dates'];

    public function __construct(public CarbonImmutable $from, public CarbonImmutable $to) {}

    public static function of(string $choice, string $from = '', string $to = ''): self
    {
        $now = CarbonImmutable::now();

        return match ($choice) {
            'last_month' => new self($now->subMonthNoOverflow()->startOfMonth(), $now->subMonthNoOverflow()->endOfMonth()),
            '7d' => new self($now->subDays(6)->startOfDay(), $now->endOfDay()),
            '30d' => new self($now->subDays(29)->startOfDay(), $now->endOfDay()),
            'this_year' => new self($now->startOfYear(), $now->endOfDay()),
            'custom' => self::custom($from, $to, $now),
            default => new self($now->startOfMonth(), $now->endOfDay()),
        };
    }

    /** Typed dates: anything unreadable becomes this month, reversed dates are swapped, at most two years. */
    private static function custom(string $from, string $to, CarbonImmutable $now): self
    {
        $read = fn (string $d) => preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $d) && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4))
            ? CarbonImmutable::parse($d) : null;
        $a = $read($from) ?? $now->startOfMonth();
        $b = $read($to) ?? $now;
        [$a, $b] = $a <= $b ? [$a, $b] : [$b, $a];

        return new self(max($a, $b->subYears(2))->startOfDay(), $b->endOfDay());
    }

    public function days(): int
    {
        return (int) $this->from->diffInDays($this->to->addSecond()->startOfDay());
    }

    public function before(): self
    {
        return new self($this->from->subDays($this->days()), $this->from->subSecond());
    }

    public function label(): string
    {
        return $this->from->format('j M Y').' – '.$this->to->format('j M Y');
    }
}

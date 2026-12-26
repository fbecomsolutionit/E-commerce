<?php

namespace App\Domain\Accounts;

/** What the shop spends money on, besides buying products (that is counted from each product's cost). */
enum ExpenseCategory: string
{
    case Ads = 'ads';
    case Courier = 'courier';
    case Packaging = 'packaging';
    case Salary = 'salary';
    case Rent = 'rent';
    case Software = 'software';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Ads => 'Ads & marketing',
            self::Courier => 'Courier bills',
            self::Packaging => 'Packaging',
            self::Salary => 'Salaries',
            self::Rent => 'Rent & utilities',
            self::Software => 'Hosting & software',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        return array_combine(array_column(self::cases(), 'value'), array_map(fn (self $c) => $c->label(), self::cases()));
    }
}

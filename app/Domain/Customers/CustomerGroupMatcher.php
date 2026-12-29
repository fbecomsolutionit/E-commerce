<?php

namespace App\Domain\Customers;

use App\Domain\Customers\Models\Customer;
use App\Domain\Customers\Models\CustomerGroup;
use Illuminate\Database\Eloquent\Builder;

/**
 * Auto-rules for customer groups. A rule is a plain customer query — the same
 * counters the fixed filters use (delivered_count, total_spent, created_at).
 * `refresh()` only ADDS matching customers; it never removes anyone, so a
 * member taken out by hand stays out until the rule is run again AND they
 * still match — in which case they come back (that is the rule doing its job).
 */
class CustomerGroupMatcher
{
    /** Does this customer match the group's auto-rule? Manual-only groups never match. */
    public function matches(CustomerGroup $group, Customer $customer): bool
    {
        return match ($group->rule_type) {
            'delivered_min' => $customer->delivered_count >= max(1, $group->rule_value ?? 2),
            'spent_min' => $customer->total_spent >= max(1, $group->rule_value ?? 1) * 100,
            'never_ordered' => $customer->orders_count === 0,
            'new_this_month' => $customer->created_at !== null && $customer->created_at->gte(now()->startOfMonth()),
            default => false,
        };
    }

    /** @return Builder<Customer> customers matching the rule (empty query for manual-only groups) */
    public function queryForRule(CustomerGroup $group): Builder
    {
        $query = Customer::query();

        return match ($group->rule_type) {
            'delivered_min' => $query->where('delivered_count', '>=', max(1, $group->rule_value ?? 2)),
            'spent_min' => $query->where('total_spent', '>=', max(1, $group->rule_value ?? 1) * 100),
            'never_ordered' => $query->where('orders_count', 0),
            'new_this_month' => $query->where('created_at', '>=', now()->startOfMonth()),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /** Add every matching customer who is not already a member. Returns how many were added. */
    public function refresh(CustomerGroup $group): int
    {
        if (! $group->hasAutoRule()) {
            return 0;
        }

        $added = 0;
        $this->queryForRule($group)->whereDoesntHave('groups', fn ($q) => $q->whereKey($group->id))
            ->select('id')->lazy(500)->each(function (Customer $customer) use ($group, &$added) {
                $group->members()->attach($customer->id, ['added_by' => 'auto']);
                $added++;
            });

        return $added;
    }
}

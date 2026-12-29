<?php

namespace App\Domain\Customers\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * An owner-defined customer group (e.g. VIP, Wholesale, Dhaka regulars).
 * Members are added by hand, or by an optional auto-rule (see
 * CustomerGroupMatcher). The old fixed behaviour filters in CustomerDirectory
 * keep working alongside — groups are an addition, not a replacement.
 *
 * @property int $id
 * @property string $name
 * @property string $color
 * @property string|null $description
 * @property string|null $rule_type
 * @property int|null $rule_value
 * @property bool $is_active
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CustomerGroup extends Model
{
    protected $guarded = ['*'];

    /** rule_type => label. rule_value means: N+ delivered orders / spent ≥ ৳N. */
    public const RULES = [
        '' => 'Manual only (no auto-rule)',
        'delivered_min' => 'Delivered orders (2+ by default)',
        'spent_min' => 'Total spent (৳ or more)',
        'never_ordered' => 'Never ordered',
        'new_this_month' => 'Joined this month',
    ];

    public const COLORS = ['#065F46', '#7C3AED', '#B45309', '#BE185D', '#0369A1', '#B91C1C', '#4D7C0F'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'rule_value' => 'integer'];
    }

    /** @return BelongsToMany<Customer, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class, 'customer_group_members')
            ->withPivot('added_by')->withTimestamps();
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function hasAutoRule(): bool
    {
        return $this->rule_type !== null && $this->rule_type !== '' && $this->rule_type !== 'none';
    }

    public function ruleLabel(): string
    {
        return self::RULES[$this->rule_type ?? ''] ?? 'Manual only';
    }
}

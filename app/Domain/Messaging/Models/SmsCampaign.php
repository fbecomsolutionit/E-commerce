<?php

namespace App\Domain\Messaging\Models;

use App\Domain\Customers\Models\CustomerGroup;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One promo SMS campaign: one customer group + one message (≤ 300 chars).
 * Recipients are snapshotted into sms_campaign_recipients at send time, so the
 * group can change while a campaign runs. Sending happens in cap-aware batches
 * (see SendSmsCampaign) and every SMS keeps a campaign reference in sms_messages.
 *
 * @property int $id
 * @property int|null $customer_group_id
 * @property string $group_name
 * @property string $name
 * @property string $body
 * @property string $status draft | scheduled | sending | sent | cancelled
 * @property Carbon|null $scheduled_at
 * @property int $total_recipients
 * @property int $sent_count
 * @property int $skipped_count
 * @property int $failed_count
 * @property int|null $created_by
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 */
class SmsCampaign extends Model
{
    protected $guarded = ['*'];

    public const STATUSES = ['draft' => 'Draft', 'scheduled' => 'Scheduled', 'sending' => 'Sending', 'sent' => 'Sent', 'cancelled' => 'Cancelled'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    /** @return BelongsTo<CustomerGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class, 'customer_group_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<SmsCampaignRecipient, $this> */
    public function recipients(): HasMany
    {
        return $this->hasMany(SmsCampaignRecipient::class);
    }

    /** @return HasMany<SmsCampaignRecipient, $this> */
    public function pendingRecipients(): HasMany
    {
        return $this->recipients()->where('status', 'pending');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function isFinished(): bool
    {
        return in_array($this->status, ['sent', 'cancelled'], true);
    }
}

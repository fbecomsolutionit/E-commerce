<?php

namespace App\Domain\Messaging\Models;

use App\Domain\Customers\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One snapshotted recipient of a campaign. The phone is stored (not just the
 * customer id) so the send is stable even if the customer changes number later.
 *
 * @property int $id
 * @property int $sms_campaign_id
 * @property int|null $customer_id
 * @property string $phone
 * @property string $status pending | sent | skipped | failed
 * @property string|null $skip_reason
 * @property int|null $sms_message_id
 */
class SmsCampaignRecipient extends Model
{
    protected $guarded = ['*'];

    /** @return BelongsTo<SmsCampaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(SmsCampaign::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<SmsMessage, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(SmsMessage::class, 'sms_message_id');
    }
}

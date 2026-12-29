<?php

namespace App\Domain\Messaging;

use App\Domain\Access\AuditLogger;
use App\Domain\Customers\Models\CustomerGroup;
use App\Domain\Messaging\Jobs\SendSmsCampaign;
use App\Domain\Messaging\Models\SmsCampaign;
use App\Domain\Messaging\Models\SmsCampaignRecipient;
use App\Domain\Messaging\Models\SmsMessage;
use App\Domain\Support\Phone;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Promo SMS campaigns (feature 30): pick a customer group, write one message,
 * send now or schedule it.
 *
 * CAPS — the caps are NOT raised for campaigns. They are the same caps a manual
 * staff SMS has (StaffSms::PER_PHONE_DAY = 3/day/phone, PER_STAFF_HOUR = 30/hr/staff),
 * enforced through the SAME RateLimiter keys StaffSms uses, so a campaign and a
 * hand-typed SMS share one budget. On top of that the SMS log itself is counted
 * (phoneSentToday), so the cap still holds even if the rate-limit cache is cleared.
 * SendSmsCampaign checks both before every single message and stops the batch
 * the moment the staff-hour cap is hit, re-queuing the rest for the next hour.
 */
class SmsCampaignService
{
    public const EVENT = 'promo';

    public function __construct(private AuditLogger $audit) {}

    /**
     * Build a draft campaign for a group. Recipients are resolved at send time,
     * not here, so the group can still change before sending.
     */
    public function create(User $staff, CustomerGroup $group, string $name, string $body, ?string $scheduledAt = null): SmsCampaign
    {
        $body = trim((string) preg_replace('/[^\P{C}\n]+/u', '', $body));
        if ($body === '' || mb_strlen($body) > StaffSms::MAX_LENGTH) {
            throw new StaffSmsException('Keep the message between 1 and '.StaffSms::MAX_LENGTH.' characters.');
        }

        $campaign = SmsCampaign::query()->create([
            'customer_group_id' => $group->id,
            'group_name' => $group->name,
            'name' => trim($name),
            'body' => $body,
            'status' => $scheduledAt ? 'scheduled' : 'draft',
            'scheduled_at' => $scheduledAt,
            'created_by' => $staff->id,
        ]);
        $this->audit->log('sms_campaign.created', $campaign, [], ['group' => $group->name]);

        return $campaign;
    }

    /**
     * Snapshot the group's members into recipients. Blocked customers and members
     * without a valid number never get a row — they are counted as skipped up
     * front, so total_recipients is the number of messages the campaign will try.
     */
    public function prepareRecipients(SmsCampaign $campaign): int
    {
        $group = $campaign->group;
        $skipped = 0;
        $added = 0;

        $members = $group
            ? $group->members()->select('customers.id', 'customers.phone', 'customers.is_blocked')->get()
            : collect();

        foreach ($members as $member) {
            $phone = Phone::normalize((string) $member->phone);
            if ($phone === null || $member->is_blocked) {
                $skipped++;
                continue;
            }
            SmsCampaignRecipient::query()->firstOrCreate(
                ['sms_campaign_id' => $campaign->id, 'phone' => $phone],
                ['customer_id' => $member->id],
            );
            $added++;
        }

        $campaign->forceFill([
            'total_recipients' => $added,
            'skipped_count' => $skipped,
            'sent_count' => 0,
            'failed_count' => 0,
        ])->save();

        return $added;
    }

    /** Send now: snapshot recipients and queue the first batch. */
    public function sendNow(SmsCampaign $campaign): void
    {
        if ($campaign->status === 'sending') {
            return; // already running — never double-queue a campaign
        }
        $this->prepareRecipients($campaign);
        $campaign->forceFill(['status' => 'sending', 'scheduled_at' => null, 'started_at' => now()])->save();
        $this->audit->log('sms_campaign.sending', $campaign, [], ['recipients' => $campaign->total_recipients]);
        SendSmsCampaign::dispatch($campaign->id)->afterCommit();
    }

    /** Schedule for later: the job is queued with a delay AND the due-command picks it up. */
    public function schedule(SmsCampaign $campaign, string $scheduledAt): void
    {
        $campaign->forceFill(['status' => 'scheduled', 'scheduled_at' => $scheduledAt])->save();
        SendSmsCampaign::dispatch($campaign->id)->afterCommit()->delay(now()->parse($scheduledAt));
    }

    /** Scheduled campaigns whose time has come (also the safety net if a delayed job was lost). */
    public function sendDue(): int
    {
        $sent = 0;
        SmsCampaign::query()->where('status', 'scheduled')->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')->limit(20)->get()
            ->each(function (SmsCampaign $campaign) use (&$sent) {
                $this->sendNow($campaign);
                $sent++;
            });

        // Resume a campaign stuck in `sending` (its job was lost, e.g. the queue
        // was cleared). A campaign that is really sending updates itself every
        // batch, so only untouched-for-an-hour ones are resumed — and the dedupe
        // key means a resumed job can never re-send a recipient.
        SmsCampaign::query()->where('status', 'sending')->where('updated_at', '<', now()->subHour())
            ->whereHas('pendingRecipients')->limit(20)->get()
            ->each(function (SmsCampaign $campaign) use (&$sent) {
                SendSmsCampaign::dispatch($campaign->id)->afterCommit();
                $sent++;
            });

        return $sent;
    }

    public function cancel(SmsCampaign $campaign): void
    {
        if ($campaign->isFinished()) {
            return;
        }
        $campaign->forceFill(['status' => 'cancelled', 'finished_at' => now()])->save();
        $this->audit->log('sms_campaign.cancelled', $campaign);
    }

    // --- Caps (shared with StaffSms) -----------------------------------------

    public static function phoneKey(string $phone): string
    {
        return 'staff-sms:phone:'.$phone;
    }

    public static function staffKey(int $staffId): string
    {
        return 'staff-sms:user:'.$staffId;
    }

    /** Promo + staff SMS logged to this number today (OTP excluded — it has its own limits). */
    public static function phoneSentToday(string $phone): int
    {
        return SmsMessage::query()->where('phone', $phone)
            ->whereIn('event', [self::EVENT, StaffSms::EVENT])
            ->where('created_at', '>=', now()->startOfDay())->count();
    }

    /** True when this number already got its 3 messages today — from any staff send. */
    public static function phoneCapReached(string $phone): bool
    {
        return RateLimiter::tooManyAttempts(self::phoneKey($phone), StaffSms::PER_PHONE_DAY)
            || self::phoneSentToday($phone) >= StaffSms::PER_PHONE_DAY;
    }

    /** How many more messages this staff member may send in the current hour (0–30). */
    public static function staffHourRoom(int $staffId): int
    {
        return max(0, RateLimiter::remaining(self::staffKey($staffId), StaffSms::PER_STAFF_HOUR));
    }

    /** Book one send against both caps (same decays StaffSms uses: 1h staff, 1 day phone). */
    public static function recordSend(string $phone, int $staffId): void
    {
        RateLimiter::hit(self::staffKey($staffId), 3600);
        RateLimiter::hit(self::phoneKey($phone), 86400);
    }
}

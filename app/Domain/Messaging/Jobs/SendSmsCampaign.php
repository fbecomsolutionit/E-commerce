<?php

namespace App\Domain\Messaging\Jobs;

use App\Domain\Messaging\Models\SmsCampaign;
use App\Domain\Messaging\Models\SmsCampaignRecipient;
use App\Domain\Messaging\Models\SmsMessage;
use App\Domain\Messaging\SmsCampaignService;
use App\Domain\Messaging\SmsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Sends one batch of a promo SMS campaign in the background.
 *
 * Cap enforcement, per message, in this order:
 *  1. Staff-hour cap (30/hr/staff, shared with StaffSms): when the sender's
 *     hour budget is used up, the job STOPS and re-queues itself for one hour
 *     later. Remaining recipients stay `pending` — nothing is lost, and no
 *     cap is ever exceeded.
 *  2. Per-phone-day cap (3/day/phone, shared with StaffSms): a recipient over
 *     the cap is marked `skipped` with a reason, and the job moves on.
 *  3. Dedupe key `campaign.{id}.{recipientId}`: a retried job can never send
 *     the same recipient twice — SmsService returns the existing message.
 *
 * At most BATCH recipients per run; while recipients remain the job re-queues
 * itself, so a big group sends steadily instead of in one burst.
 */
class SendSmsCampaign implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const BATCH = 50;

    public int $tries = 3;

    public function __construct(public int $campaignId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [300, 3600];
    }

    public function handle(SmsService $sms): void
    {
        $campaign = SmsCampaign::query()->find($this->campaignId);
        if (! $campaign || $campaign->status !== 'sending') {
            return; // cancelled, finished, or never started
        }
        if (! $sms->isAvailable()) {
            // SMS not set up yet: try again in an hour instead of dropping the campaign.
            Log::warning('SMS campaign paused: SMS is not set up', ['campaign' => $campaign->id]);
            $this->release(3600);

            return;
        }

        $staffId = (int) $campaign->created_by;
        $sent = 0;
        $skipped = 0;
        $failed = 0;

        $pending = $campaign->pendingRecipients()->orderBy('id')->limit(self::BATCH)->get();

        foreach ($pending as $recipient) {
            // Cap 1 — staff hour budget used up: stop now, try again in an hour.
            if ($staffId > 0 && SmsCampaignService::staffHourRoom($staffId) <= 0) {
                $this->release(3600);
                $this->saveCounts($campaign, $sent, $skipped, $failed);

                return;
            }

            // Cap 2 — this number already got its 3 messages today.
            if (SmsCampaignService::phoneCapReached($recipient->phone)) {
                $recipient->forceFill(['status' => 'skipped', 'skip_reason' => 'Daily limit (3/day) reached'])->save();
                $skipped++;
                continue;
            }

            $message = $sms->send(
                $recipient->phone,
                $campaign->body,
                SmsCampaignService::EVENT,
                'campaign.'.$campaign->id.'.'.$recipient->id,
            );

            if ($message === null) {
                // Dedupe key already sent (a retried job) — count it as sent, never twice.
                $existing = SmsMessage::query()
                    ->where('dedupe_key', 'campaign.'.$campaign->id.'.'.$recipient->id)->first();
                $recipient->forceFill(['status' => 'sent', 'sms_message_id' => $existing?->id])->save();
                $sent++;
                continue;
            }

            $message->forceFill(['sms_campaign_id' => $campaign->id])->save();
            if ($staffId > 0) {
                SmsCampaignService::recordSend($recipient->phone, $staffId);
            }

            if ($message->status === 'sent') {
                $recipient->forceFill(['status' => 'sent', 'sms_message_id' => $message->id])->save();
                $sent++;
            } else {
                $recipient->forceFill(['status' => 'failed', 'skip_reason' => mb_substr((string) $message->error, 0, 120) ?: 'Provider refused'])->save();
                $failed++;
            }
        }

        $this->saveCounts($campaign, $sent, $skipped, $failed);

        if ($campaign->pendingRecipients()->exists()) {
            // More to go — next batch. When the staff-hour cap stopped us, the
            // release(3600) above already re-queued; here the cap still has room.
            self::dispatch($campaign->id)->delay(now()->addSeconds(30));
        } else {
            $campaign->forceFill(['status' => 'sent', 'finished_at' => now()])->save();
        }
    }

    private function saveCounts(SmsCampaign $campaign, int $sent, int $skipped, int $failed): void
    {
        $campaign->forceFill([
            'sent_count' => $campaign->sent_count + $sent,
            'skipped_count' => $campaign->skipped_count + $skipped,
            'failed_count' => $campaign->failed_count + $failed,
        ])->save();
    }
}

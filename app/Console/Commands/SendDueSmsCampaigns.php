<?php

namespace App\Console\Commands;

use App\Domain\Messaging\SmsCampaignService;
use Illuminate\Console\Command;

/**
 * Send scheduled promo SMS campaigns whose time has come. Also the safety net
 * for a delayed job that was lost (e.g. the queue was cleared): a campaign
 * stuck in `scheduled` is picked up here. Runs from the scheduler every 5 min.
 */
class SendDueSmsCampaigns extends Command
{
    protected $signature = 'sms:send-due-campaigns';

    protected $description = 'Send scheduled promo SMS campaigns whose time has come';

    public function handle(SmsCampaignService $campaigns): int
    {
        $sent = $campaigns->sendDue();
        $this->components->info("{$sent} scheduled campaign(s) started.");

        return self::SUCCESS;
    }
}

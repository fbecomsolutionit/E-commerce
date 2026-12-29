<?php

namespace App\Console\Commands;

use App\Domain\Chatbot\ShopKnowledge;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Rebuild the chatbot's shop-knowledge snapshot (products, prices, stock,
 * categories, pages, owner Q&A) from live data. Scheduled hourly
 * (routes/console.php). This is a cache refresh, not training: the agent
 * reads the snapshot at answer time, so new products and price changes are
 * known automatically without anyone retraining a model.
 */
#[Signature('fbecomsolutionit:chatbot-sync')]
#[Description('Rebuild the chatbot shop-knowledge snapshot from live data.')]
class ChatbotSync extends Command
{
    public function handle(ShopKnowledge $knowledge): int
    {
        $snapshot = $knowledge->refresh();
        $this->info('Chatbot knowledge refreshed: '.(int) $snapshot['product_count'].' products, '.count($snapshot['knowledge']).' owner Q&A pairs.');

        return self::SUCCESS;
    }
}

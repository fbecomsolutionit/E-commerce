<?php

namespace App\Domain\Chatbot;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Chatbot\Models\ChatbotKnowledge;
use App\Domain\Content\Models\Page;
use App\Domain\Payments\PaymentManager;
use App\Domain\Shipping\Models\District;
use App\Domain\Support\Money;
use Illuminate\Support\Facades\Cache;

/**
 * Shop knowledge snapshot: the facts the chatbot answers from, rebuilt from
 * LIVE shop data (never trained into a model). The hourly sync command
 * (fbecomsolutionit:chatbot-sync) refreshes the cache; the snapshot is cached
 * for one hour, and the next chat after it expires rebuilds it. New products,
 * price changes and new pages are therefore known automatically — the owner
 * only writes the things the catalogue cannot say (policies, offers) as
 * knowledge Q&A pairs.
 *
 * Nothing here leaves the shop except inside the LLM call itself, exactly
 * like the product list the model already sees through its tools.
 */
class ShopKnowledge
{
    public const CACHE_KEY = 'chatbot.knowledge-snapshot';

    public function __construct(private PaymentManager $payments) {}

    /** @return array<string, mixed> */
    public function snapshot(): array
    {
        return Cache::remember(self::CACHE_KEY, 3600, fn () => $this->build());
    }

    public function refresh(): array
    {
        Cache::forget(self::CACHE_KEY);

        return $this->snapshot();
    }

    /** Short text version of the snapshot for the LLM system prompt. */
    public function forPrompt(): string
    {
        $s = $this->snapshot();
        $lines = [
            'Shop: '.$s['shop_name'].($s['tagline'] !== '' ? ' — '.$s['tagline'] : ''),
            'Phone: '.$s['phone'],
            'Payment: '.$s['payment'],
            'Delivery: '.$s['delivery'],
            'Catalogue: '.$s['product_count'].' products in '.$s['category_count'].' categories.',
        ];
        if ($s['top_sellers'] !== []) {
            $lines[] = 'Best sellers: '.implode('; ', array_map(
                fn ($p) => $p['name'].' ('.$p['price'].($p['in_stock'] ? '' : ', out of stock').')',
                $s['top_sellers'],
            ));
        }
        if ($s['pages'] !== []) {
            $lines[] = 'Shop pages: '.implode(', ', $s['pages']).'.';
        }
        foreach ($s['knowledge'] as $qa) {
            $lines[] = 'Q: '.$qa['question'].' A: '.$qa['answer'];
        }

        return implode("\n", $lines);
    }

    /** @return array<string, mixed> */
    private function build(): array
    {
        // Full rows on purpose: inStock() reads stock/preorder columns, so a
        // partial select would answer stock wrongly.
        $top = Product::query()->visible()->orderByDesc('sold_count')->limit(10)->get();
        $categories = Category::query()->active()->ordered()->get(['name', 'slug']);

        return [
            'shop_name' => (string) settings('business.name', config('app.name')),
            'tagline' => (string) settings('business.tagline', ''),
            'phone' => (string) settings('business.phone', ''),
            'payment' => $this->payments->codEnabled()
                ? 'Cash on delivery. The customer pays the delivery person.'
                : 'Online payment on the website.',
            'delivery' => 'Delivery across Bangladesh ('.District::query()->where('is_active', true)->count().' districts). Ask for the district to quote the exact charge.',
            'product_count' => Product::query()->visible()->count(),
            'category_count' => $categories->count(),
            'categories' => $categories->map(fn ($c) => ['name' => $c->name, 'slug' => $c->slug])->all(),
            'top_sellers' => $top->map(fn (Product $p) => [
                'name' => $p->name,
                'slug' => $p->slug,
                'price' => Money::format((int) $p->price),
                'in_stock' => $p->inStock(),
            ])->all(),
            'pages' => Page::query()->published()->orderBy('position')->limit(20)->pluck('title')->all(),
            'knowledge' => ChatbotKnowledge::query()->where('is_active', true)->orderBy('id')
                ->get(['question', 'answer'])->map(fn ($k) => ['question' => $k->question, 'answer' => $k->answer])->all(),
        ];
    }
}

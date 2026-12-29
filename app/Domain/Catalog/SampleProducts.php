<?php

namespace App\Domain\Catalog;

use App\Domain\Catalog\Actions\SaveProduct;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Services\ImageProcessor;
use App\Domain\Settings\SettingsRepository;
use Database\Seeders\Demo\DemoCatalogSeeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * "Add sample products" on an empty products page: a dozen products with photos, so a new owner
 * sees the shop working, and one button to take them all out again.
 *
 * Unlike the demo seeder this works on a live shop, so it adds nothing made up about customers: no
 * sold counts, no reviews, no orders. The names of what was added are kept in settings; a product
 * the owner renamed is theirs and is never removed.
 */
class SampleProducts
{
    /** SKUs from the demo catalogue (the bundle needs the first three). */
    public const SKUS = [
        'HON-SUN', 'OIL-MUS', 'GHE-COW', 'DAT-MED-500', 'NUT-MIX', 'DAT-AJW-1K', 'NUT-CAS-500', 'NUT-PIS-250',
        'BEV-GRT-100', 'BEV-COF-250', 'SPC-CIN-100', 'CMB-KITCHEN',
    ];

    private const KEY = 'catalog.samples';

    public function __construct(private SettingsRepository $settings, private SaveProduct $saver, private ImageProcessor $images) {}

    /** How many sample products are still in the shop. */
    public function count(): int
    {
        return $this->present()->count();
    }

    /** How many are left to add. */
    public function missing(): int
    {
        return count($this->toAdd());
    }

    /** Add the next $limit (photos take a moment each, so the page asks a few at a time). Returns how many were added. */
    public function add(int $limit = 3): int
    {
        $added = 0;
        foreach (array_slice($this->toAdd(), 0, $limit) as $data) {
            $categories = array_map(fn (string $name) => $this->category($name)->id, $data['categories']);
            $product = $this->saver->handle(null, $this->input($data, $categories));
            $photo = database_path('seeders/Demo/photos/products/'.($data['photo'] ?? $product->slug).'.jpg');
            if (is_file($photo)) {
                $stored = $this->images->store($photo, 'products');
                $product->images()->create([...Arr::only($stored, ['path', 'sizes', 'width', 'height']), 'alt' => $product->name, 'position' => 0]);
            }
            $this->remember('products', $product->id, $product->name);
            $added++;
        }
        $this->forgetCaches();

        return $added;
    }

    /** Take the samples out. A sample somebody ordered goes to the trash, so the order keeps its product. */
    public function remove(): int
    {
        $products = $this->present()->sortByDesc(fn (Product $p) => $p->isBundle()); // bundles first: they hold on to their parts
        foreach ($products as $product) {
            if (DB::table('order_items')->where('product_id', $product->id)->exists()
                || DB::table('bundle_items')->where('component_product_id', $product->id)->exists()) {
                $product->delete();

                continue;
            }
            ProductImage::query()->where('product_id', $product->id)->get()->each(function (ProductImage $image) {
                $this->images->delete($image);
                $image->delete();
            });
            $product->forceDelete();
        }

        $names = $this->saved('categories');
        $samples = $products->pluck('id')->all(); // a renamed sample is the owner's and keeps its category
        // Sub-categories first, and only categories that hold nothing of the owner's.
        foreach (Category::query()->whereKey(array_keys($names))->get()->sortByDesc('parent_id') as $category) {
            if ($category->name === $names[$category->id] && ! $category->products()->withTrashed()->whereNotIn('products.id', $samples)->exists()
                && ! Category::query()->where('parent_id', $category->id)->exists()) {
                if ($category->image_path) {
                    Storage::disk(config('fbecomsolutionit.media_disk'))->delete($category->image_path);
                }
                $category->delete();
            }
        }
        $this->settings->forget(self::KEY);
        $this->forgetCaches();

        return $products->count();
    }

    /** @return Collection<int, Product> samples the owner has not renamed */
    private function present(): Collection
    {
        $names = $this->saved('products');

        return $names === [] ? collect() : Product::query()->whereKey(array_keys($names))->get()->filter(fn (Product $p) => $p->name === $names[$p->id])->values();
    }

    /** @return list<array<string, mixed>> */
    private function toAdd(): array
    {
        $taken = Product::withTrashed()->whereIn('sku', self::SKUS)->pluck('sku')->all();
        $all = collect(DemoCatalogSeeder::products())->keyBy('sku');

        return array_values(array_filter(array_map(fn ($sku) => in_array($sku, $taken, true) ? null : $all->get($sku), self::SKUS)));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $categories
     * @return array<string, mixed>
     */
    private function input(array $data, array $categories): array
    {
        $cost = fn (int $price) => intdiv($price * 7, 1000) * 100; // a believable buying price, in whole taka

        return [
            'attributes' => [
                'type' => $data['type'], 'name' => $data['name'], 'slug' => '', 'sku' => $data['sku'],
                'short_description' => $data['short'],
                'description' => str_replace('Sample product for the FB Ecom Solution IT demo store.', 'Sample product. Change it or remove it before you start selling.', $data['description']),
                'price' => $data['price'] ?? 0, 'compare_at_price' => $data['compare'] ?? null,
                'cost_price' => isset($data['price']) && $data['type'] === 'simple' ? $cost($data['price']) : null,
                'track_stock' => true, 'low_stock_threshold' => 5, 'allow_backorder' => false, 'bundle_stock_mode' => 'components',
                'status' => 'active', 'is_featured' => false, 'unit_label' => $data['unit'] ?? null,
                'position' => (int) array_search($data['sku'], self::SKUS, true),
            ],
            'stock' => $data['stock'] ?? 0,
            'category_ids' => $categories,
            'tags' => [],
            'options' => $data['options'] ?? [],
            'variants' => array_map(fn ($v) => $v + ['cost_price' => $cost($v['price'])], $data['variants'] ?? []),
            'bundle_items' => array_map(fn ($b) => [
                'product_id' => ($part = Product::query()->where('sku', $b[0])->firstOrFail())->id,
                'variant_id' => $b[1] ? $part->variants()->where('title', $b[1])->value('id') : null,
                'quantity' => $b[2],
            ], $data['bundle'] ?? []),
        ];
    }

    /** The shop's own category with this name, or a new one with its picture (and its parent). */
    private function category(string $name): Category
    {
        if ($found = Category::query()->where('slug', Str::slug($name))->first()) {
            return $found;
        }
        [, $bangla, $picture, $parent] = collect(DemoCatalogSeeder::categories())->firstWhere(0, $name);
        $category = new Category([
            'name' => $name, 'slug' => Str::slug($name), 'description' => $bangla, 'is_active' => true, 'show_on_home' => true,
            'position' => (int) Category::query()->max('position') + 1, 'parent_id' => $parent ? $this->category($parent)->id : null,
        ]);
        $file = database_path('seeders/Demo/photos/categories/'.$picture.'.png');
        if (is_file($file)) {
            $category->image_path = $this->images->store($file, 'categories', ['card' => 480])['path'];
        }
        $category->save();
        $this->remember('categories', $category->id, $name);

        return $category;
    }

    /** @return array<int, string> id => name when it was added */
    private function saved(string $what): array
    {
        $saved = $this->settings->get(self::KEY);

        return is_array($saved[$what] ?? null) ? $saved[$what] : [];
    }

    private function remember(string $what, int $id, string $name): void
    {
        $all = (array) $this->settings->get(self::KEY);
        $all[$what] = [$id => $name] + (array) ($all[$what] ?? []);
        $this->settings->set(self::KEY, $all);
    }

    private function forgetCaches(): void
    {
        foreach (['seo.sitemap', 'seo.product-feed', 'seo.llms'] as $key) {
            Cache::forget($key);
        }
    }
}

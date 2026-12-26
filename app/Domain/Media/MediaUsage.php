<?php

namespace App\Domain\Media;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Content\Models\Banner;
use App\Domain\Customers\Models\Customer;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Reviews\Models\Review;
use App\Domain\Settings\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Where each uploaded file is used. Every stored file name holds a random 20-character code, so a
 * file is "used" wherever that code appears: product photos, categories, banners, settings,
 * landing pages, product page designs, reviews, profile pictures and pages.
 *
 * COLUMNS is the one list of places: finding, replacing and the "unused" filter all read it. A new
 * feature that stores a photo adds its column here.
 */
final class MediaUsage
{
    /** table => columns that may hold a file path (plain, in JSON or in HTML) */
    public const COLUMNS = [
        'product_images' => ['path', 'sizes'],
        'categories' => ['image_path'],
        'banners' => ['image_path', 'image_sizes'],
        'landing_pages' => ['og_image_path', 'settings'],
        'landing_page_sections' => ['data'],
        'products' => ['page_design', 'description'],
        'pages' => ['body'],
        'reviews' => ['images', 'screenshot', 'avatar_path'],
        'customers' => ['avatar_path'],
        'users' => ['avatar_path'],
        'settings' => ['value'],
    ];

    private const CODE = '/(?<![0-9a-f])[0-9a-f]{20}(?=[-.])/';

    /** @return array<string, int> code => in how many places it is used */
    public function counts(): array
    {
        $counts = [];
        foreach (self::COLUMNS as $table => $columns) {
            $query = DB::table($table)->select($columns);
            if ($table === 'settings') {
                $query->where('is_secret', false);
            }
            // Only rows that can hold a file: keeps long texts without photos out of memory.
            $query->where(fn ($q) => array_map(fn ($c) => $q->orWhere($c, 'like', '%.webp%')->orWhere($c, 'like', '%.png%')->orWhere($c, 'like', '%.mp4%')->orWhere($c, 'like', '%.webm%'), $columns));
            foreach ($query->cursor() as $row) {
                foreach ($this->codes(implode(' ', array_map('strval', (array) $row))) as $code) {
                    $counts[$code] = ($counts[$code] ?? 0) + 1;
                }
            }
        }

        return $counts;
    }

    /** @return list<string> the different file codes in a text */
    public function codes(string $text): array
    {
        preg_match_all(self::CODE, $text, $m);

        return array_values(array_unique($m[0]));
    }

    /**
     * The places one file is used, for people: what it is, a link to change it, and whether the
     * library may take the photo out by itself ("removable") or it must be changed there first.
     *
     * @return list<array{label: string, url: string|null, removable: bool}>
     */
    public function places(string $code): array
    {
        $this->assertCode($code);
        $like = '%'.$code.'%';
        $places = [];
        $add = function (string $label, ?string $url, bool $removable) use (&$places) {
            $places[] = ['label' => $label, 'url' => $url, 'removable' => $removable];
        };

        foreach (ProductImage::query()->where('path', 'like', $like)->orWhere('sizes', 'like', $like)->get() as $image) {
            $product = Product::withTrashed()->find($image->product_id);
            $add('Product: '.($product->name ?? 'deleted product'), $product && ! $product->trashed() ? route('admin.products.edit', $product) : null, true);
        }
        foreach (Category::query()->where('image_path', 'like', $like)->get() as $category) {
            $add('Category: '.$category->name, route('admin.categories.index'), true);
        }
        foreach (Banner::query()->where('image_path', 'like', $like)->get() as $banner) {
            $add('Banner: '.($banner->title ?: 'without a headline'), route('admin.content.banners'), false);
        }
        foreach (LandingPage::query()->where('og_image_path', 'like', $like)->orWhere('settings', 'like', $like)
            ->orWhereIn('id', DB::table('landing_page_sections')->where('data', 'like', $like)->select('landing_page_id'))->get() as $page) {
            $add('Landing page: '.$page->title, route('admin.landing.edit', $page), false);
        }
        foreach (Product::query()->where('page_design', 'like', $like)->get() as $product) {
            $add('Page design of: '.$product->name, route('admin.products.page', $product), false);
        }
        foreach (Product::query()->where('description', 'like', $like)->get() as $product) {
            $add('Description of: '.$product->name, route('admin.products.edit', $product), false);
        }
        foreach (DB::table('pages')->where('body', 'like', $like)->get(['title']) as $page) {
            $add('Page: '.$page->title, route('admin.content.pages'), false);
        }
        foreach (Review::query()->where('images', 'like', $like)->orWhere('screenshot', 'like', $like)->orWhere('avatar_path', 'like', $like)->get() as $review) {
            $add('Review by '.($review->name ?: 'a customer'), route('admin.reviews.index'), true);
        }
        if (Customer::query()->where('avatar_path', 'like', $like)->exists()) {
            $add('Profile picture of a customer', null, true);
        }
        foreach (User::query()->where('avatar_path', 'like', $like)->get() as $user) {
            $add('Profile picture of '.$user->name, null, true);
        }
        foreach (Setting::query()->where('is_secret', false)->where('value', 'like', $like)->get() as $setting) {
            $key = $setting->group.'.'.$setting->key;
            [$label, $route] = match ($key) {
                'business.logo_path' => ['Shop logo', 'admin.settings.business'],
                'business.favicon_path' => ['Browser icon (favicon)', 'admin.settings.business'],
                'storefront.hero_image_path' => ['Home page main photo', 'admin.settings.storefront'],
                default => ['Setting: '.$key, 'admin.settings.business'],
            };
            $add($label, route($route), in_array($key, ['business.logo_path', 'business.favicon_path', 'storefront.hero_image_path'], true));
        }

        return $places;
    }

    /** Point everything that uses the old file at the new one (only the code in the name differs). */
    public function rewrite(string $old, string $new): void
    {
        $this->assertCode($old);
        $this->assertCode($new);
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                DB::table($table)->when($table === 'settings', fn ($q) => $q->where('is_secret', false))
                    ->where($column, 'like', '%'.$old.'%')
                    ->update([$column => DB::raw("REPLACE(`{$column}`, '{$old}', '{$new}')")]);
            }
        }
        settings()->flush();
    }

    /** Take a file out of the places marked "removable" in places(). */
    public function detach(string $code): void
    {
        $this->assertCode($code);
        $like = '%'.$code.'%';
        ProductImage::query()->where('path', 'like', $like)->orWhere('sizes', 'like', $like)->delete();
        foreach (['categories', 'customers', 'users', 'reviews'] as $table) {
            $column = $table === 'categories' ? 'image_path' : 'avatar_path';
            DB::table($table)->where($column, 'like', $like)->update([$column => null]);
        }
        foreach (Review::query()->where('images', 'like', $like)->orWhere('screenshot', 'like', $like)->get() as $review) {
            $images = array_values(array_filter((array) $review->images, fn ($i) => ! str_contains((string) json_encode($i), $code)));
            $review->forceFill([
                'images' => $images ?: null,
                'screenshot' => str_contains((string) json_encode($review->screenshot), $code) ? null : $review->screenshot,
            ])->save();
        }
        foreach (['business.logo_path', 'business.favicon_path', 'storefront.hero_image_path'] as $key) {
            if (str_contains((string) settings()->get($key), $code)) {
                settings()->set($key, null);
            }
        }
    }

    /** Codes go into SQL and LIKE patterns: nothing but 20 hex characters gets through. */
    private function assertCode(string $code): void
    {
        if (preg_match('/\A[0-9a-f]{20}\z/', $code) !== 1) {
            throw new InvalidArgumentException('Not a file code.');
        }
    }
}

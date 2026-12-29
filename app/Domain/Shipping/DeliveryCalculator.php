<?php

namespace App\Domain\Shipping;

use App\Domain\Cart\CartLine;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Orders\Models\Order;
use App\Domain\Shipping\Models\DeliveryZone;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Thana;

/**
 * Works out the delivery zone and charge for an address.
 * Order: thana override → district zone → default zone.
 */
class DeliveryCalculator
{
    /** Weight (grams) of one item whose product has no weight saved — the same 0.5 kg the couriers used to be told for every item. */
    public const DEFAULT_UNIT_WEIGHT_GRAMS = 500;

    /** Weight of one unit: the variant's weight, else the product's, else the default. */
    public static function unitWeightGrams(?ProductVariant $variant, ?Product $product): int
    {
        return max(0, (int) ($variant?->weight_grams ?? $product?->weight_grams ?? self::DEFAULT_UNIT_WEIGHT_GRAMS));
    }

    /** Total weight in grams of cart lines (variant/product weight × quantity). */
    public function totalWeightGrams(iterable $lines): int
    {
        $total = 0;
        foreach ($lines as $line) {
            $total += self::unitWeightGrams($line->variant ?? null, $line->product) * max(0, (int) $line->quantity);
        }

        return $total;
    }

    /** Total weight in grams of an order, resolved from its items' products/variants. */
    public static function orderWeightGrams(Order $order): int
    {
        $order->loadMissing(['items.product', 'items.variant']);
        $total = 0;
        foreach ($order->items as $item) {
            $total += self::unitWeightGrams($item->variant, $item->product) * max(0, (int) $item->quantity);
        }

        return $total;
    }

    /**
     * Extra delivery charge (poisha) for the parcel's weight, from
     * Settings → Delivery & checkout: the first `checkout.weight_free_grams`
     * grams are free, then `checkout.weight_per_kg` per started kg.
     * 0 when the per-kg rate is off (empty).
     */
    public function weightCharge(int $totalGrams): int
    {
        $perKg = max(0, (int) settings('checkout.weight_per_kg', 0));
        if ($perKg <= 0 || $totalGrams <= 0) {
            return 0;
        }
        $billable = max(0, $totalGrams - max(0, (int) settings('checkout.weight_free_grams', self::DEFAULT_UNIT_WEIGHT_GRAMS)));
        if ($billable <= 0) {
            return 0;
        }

        return (int) ceil($billable / 1000) * $perKg;
    }
    public function zoneFor(?int $districtId, ?int $thanaId): ?DeliveryZone
    {
        if ($thanaId) {
            $thana = Thana::query()->with('zone', 'district.zone')->find($thanaId);
            if ($thana?->zone) {
                return $thana->zone;
            }
            if ($thana?->district?->zone) {
                return $thana->district->zone;
            }
        }
        if ($districtId && ($district = District::query()->with('zone')->find($districtId))?->zone) {
            return $district->zone;
        }

        return DeliveryZone::query()->where('is_default', true)->first()
            ?? DeliveryZone::query()->orderByDesc('charge')->first();
    }

    /**
     * Charge in poisha for this zone and cart subtotal: free above the area's own limit, and free above
     * the shop-wide limit (Settings → Delivery & checkout → "Free delivery above a limit") for every area.
     */
    public function charge(?DeliveryZone $zone, int $subtotal, bool $freeDelivery = false): int
    {
        if (! $zone || $freeDelivery) {
            return 0;
        }
        if ($zone->free_delivery_over !== null && $subtotal >= $zone->free_delivery_over) {
            return 0;
        }
        $shopWide = self::shopFreeOver();
        if ($shopWide > 0 && $subtotal >= $shopWide) {
            return 0;
        }

        return $zone->charge;
    }

    /**
     * Charge in poisha for an order of these products, honouring each product's own
     * delivery setting (Admin → Products → Delivery charge):
     *
     * - "default" products use the area charge above (free above the area's threshold);
     * - "free" products add nothing;
     * - "fixed" products cost their own fixed charge, wherever the address is.
     *
     * One order is one parcel, so the order pays the highest of those charges once.
     * Free delivery from a coupon or landing page makes the whole order free.
     * Returns null when the charge depends on an address that is not known yet.
     *
     * @param  iterable<Product>  $products
     */
    public function chargeFor(?DeliveryZone $zone, iterable $products, int $subtotal, bool $freeDelivery = false): ?int
    {
        if ($freeDelivery) {
            return 0;
        }

        $charges = [];
        $needsArea = false;
        foreach ($products as $product) {
            $own = $product->deliveryChargeOverride();
            if ($own === null) {
                $needsArea = true;
            } else {
                $charges[] = $own;
            }
        }

        // No products, or at least one product that uses the area charge.
        if ($needsArea || $charges === []) {
            if (! $zone) {
                return null;
            }
            $charges[] = $this->charge($zone, $subtotal);
        }

        return max($charges);
    }

    /**
     * chargeFor() plus the weight charge for these cart lines. The weight
     * charge never applies to a free delivery (coupon, landing page or above
     * a free-delivery threshold): free stays free.
     * Returns null when the charge depends on an address that is not known yet.
     *
     * @param  iterable<CartLine>  $lines
     */
    public function chargeForLines(?DeliveryZone $zone, iterable $lines, int $subtotal, bool $freeDelivery = false): ?int
    {
        $list = [];
        foreach ($lines as $line) {
            $list[] = $line;
        }
        $base = $this->chargeFor($zone, array_map(fn (CartLine $l) => $l->product, $list), $subtotal, $freeDelivery);
        if ($base === null || $base === 0) {
            return $base;
        }

        return $base + $this->weightCharge($this->totalWeightGrams($list));
    }

    /** Shop-wide "free delivery over" in poisha (0 = off). */
    public static function shopFreeOver(): int
    {
        return max(0, (int) settings('checkout.free_delivery_over', 0));
    }
}

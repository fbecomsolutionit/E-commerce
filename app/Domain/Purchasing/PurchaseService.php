<?php

namespace App\Domain\Purchasing;

use App\Domain\Accounts\Models\CashTransaction;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\InventoryService;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\PurchaseOrderItem;
use App\Domain\Purchasing\Models\Supplier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Purchase orders: create, receive (goods in → stock up), pay the supplier
 * down, cancel a draft. Stock moves only through InventoryService, with
 * reason "restock" and the purchase order as the reference — the same ledger
 * entry a manual restock writes, so the stock history shows where the goods
 * came from.
 *
 * Deliberately NOT here: changing the product's cost_price on receipt (the
 * agreed cost is recorded on the purchase line; the catalog price stays as
 * the owner set it), and any due ledger — the due lives on the purchase
 * itself (total_paid / balance_due). There is also no per-payment row
 * (no PurchasePayment model): each supplier payment only moves the two
 * counters, plus a CashTransaction when a cash account is given. That is a
 * known audit gap — a future PurchasePayment row (like DuePayment) would
 * let a payment be listed and reversed on its own.
 */
class PurchaseService
{
    public function __construct(private InventoryService $inventory) {}

    /**
     * @param  list<array{product_id: int, product_variant_id: int|null, quantity: int, cost_price: int}>  $lines
     */
    public function create(Supplier $supplier, array $lines, ?string $note, ?int $createdBy): PurchaseOrder
    {
        $clean = $this->cleanLines($lines);

        return DB::transaction(function () use ($supplier, $clean, $note, $createdBy) {
            $order = new PurchaseOrder;
            $order->forceFill([
                // Temporary number (unique per attempt, so two staff creating at
                // once cannot collide) — replaced with PO-000123 below.
                'po_number' => 'PO-TMP-'.strtoupper(Str::random(8)),
                'supplier_id' => $supplier->id,
                'status' => 'draft',
                'subtotal' => 0,
                'total_paid' => 0,
                'balance_due' => 0,
                'note' => $note,
                'created_by' => $createdBy,
            ])->save();
            // The number is only readable once the row exists.
            $order->forceFill(['po_number' => 'PO-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT)])->save();

            $this->saveLines($order, $clean);
            $this->refreshTotals($order->refresh());

            return $order->refresh();
        });
    }

    /**
     * Change the lines of a draft (its supplier and note too). Received or
     * cancelled orders are history: they cannot be edited.
     *
     * @param  list<array{product_id: int, product_variant_id: int|null, quantity: int, cost_price: int}>  $lines
     */
    public function updateDraft(PurchaseOrder $order, Supplier $supplier, array $lines, ?string $note): PurchaseOrder
    {
        if (! $order->isDraft()) {
            throw new InvalidArgumentException('Only a draft purchase order can be changed.');
        }
        $clean = $this->cleanLines($lines);

        return DB::transaction(function () use ($order, $supplier, $clean, $note) {
            $order->forceFill(['supplier_id' => $supplier->id, 'note' => $note])->save();
            $order->items()->delete();
            $this->saveLines($order, $clean);
            $this->refreshTotals($order->refresh());

            return $order->refresh();
        });
    }

    /**
     * Goods received: every line goes into stock (reason "restock", this
     * purchase as the reference) and the order becomes "received". Runs once:
     * a received order cannot be received again, so the stock cannot double.
     */
    public function receive(PurchaseOrder $order): PurchaseOrder
    {
        if (! $order->isDraft()) {
            throw new InvalidArgumentException('Only a draft purchase order can be received.');
        }

        return DB::transaction(function () use ($order) {
            // Re-fetch under a row lock and re-check: two staff receiving the
            // same order at once must not both add its lines to stock (H-3).
            /** @var PurchaseOrder $locked */
            $locked = PurchaseOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isDraft()) {
                throw new InvalidArgumentException('Only a draft purchase order can be received.');
            }
            $locked->loadMissing('items.product', 'items.variant');

            foreach ($locked->items as $item) {
                /** @var PurchaseOrderItem $item */
                $product = $item->product;
                $variant = $item->product_variant_id ? $item->variant : null;
                if (! $product) {
                    throw new InvalidArgumentException('A product on this purchase order no longer exists.');
                }
                $this->inventory->adjust($product, $variant, $item->quantity, 'restock', $locked,
                    'Purchase '.$locked->po_number.' received from '.$locked->supplier->name);
            }

            $locked->forceFill(['status' => 'received', 'received_at' => now()])->save();

            return $locked->refresh();
        });
    }

    /**
     * Pay the supplier part of what this purchase still owes (never more than
     * the due). When a cash account is given, the matching money-out movement
     * is written in the same transaction, so the cash ledger stays true (M-9).
     * The caller (Purchases page) passes the account the staff member chose;
     * without one no cash movement is recorded.
     */
    public function recordPayment(PurchaseOrder $order, int $amountPoisha, ?int $cashAccountId = null, ?int $userId = null): PurchaseOrder
    {
        if ($order->status === 'cancelled') {
            throw new InvalidArgumentException('A cancelled purchase order takes no payments.');
        }
        if ($amountPoisha <= 0) {
            throw new InvalidArgumentException('Enter an amount above ৳0.');
        }

        return DB::transaction(function () use ($order, $amountPoisha, $cashAccountId, $userId) {
            // Lock the row and re-check the cap against the locked values:
            // two staff paying at once must not overpay the order (H-4).
            /** @var PurchaseOrder $locked */
            $locked = PurchaseOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'cancelled') {
                throw new InvalidArgumentException('A cancelled purchase order takes no payments.');
            }
            if ($amountPoisha > $locked->balance_due) {
                throw new InvalidArgumentException('That is more than the ৳'.number_format($locked->balance_due / 100, 2).' still due on this purchase.');
            }

            $locked->forceFill([
                'total_paid' => $locked->total_paid + $amountPoisha,
                'balance_due' => $locked->balance_due - $amountPoisha,
            ])->save();

            if ($cashAccountId !== null) {
                // forceFill, not ::create(): CashTransaction is totally
                // guarded ($guarded = ['*']), so ::create() always throws a
                // MassAssignmentException — forceFill is the codebase pattern.
                (new CashTransaction)->forceFill([
                    'cash_account_id' => $cashAccountId,
                    'direction' => 'out',
                    'amount' => $amountPoisha,
                    'category' => 'supplier_payment',
                    'reference_type' => PurchaseOrder::class,
                    'reference_id' => $locked->id,
                    'note' => 'Supplier payment: '.$locked->po_number.' ('.$locked->supplier->name.')',
                    'transacted_on' => now()->toDateString(),
                    'user_id' => $userId,
                ])->save();
            }

            return $locked->refresh();
        });
    }

    /** A draft that will never arrive: no stock moves, the record stays for the books. */
    public function cancel(PurchaseOrder $order): PurchaseOrder
    {
        if (! $order->isDraft()) {
            throw new InvalidArgumentException('Only a draft purchase order can be cancelled. Received goods stay received.');
        }
        $order->forceFill(['status' => 'cancelled'])->save();

        return $order->refresh();
    }

    /**
     * @param  list<array{product_id: int, product_variant_id: int|null, quantity: int, cost_price: int}>  $lines
     * @return list<array{product_id: int, product_variant_id: int|null, quantity: int, cost_price: int, line_total: int}>
     */
    private function cleanLines(array $lines): array
    {
        if ($lines === []) {
            throw new InvalidArgumentException('Add at least one product to the purchase order.');
        }
        $clean = [];
        foreach ($lines as $line) {
            $productId = (int) ($line['product_id'] ?? 0);
            $variantId = isset($line['product_variant_id']) && $line['product_variant_id'] !== null ? (int) $line['product_variant_id'] : null;
            $quantity = (int) ($line['quantity'] ?? 0);
            $cost = (int) ($line['cost_price'] ?? 0);
            if ($productId <= 0 || $quantity < 1 || $cost < 0) {
                throw new InvalidArgumentException('Each line needs a product, a quantity of at least 1, and a cost price of ৳0 or more.');
            }
            $product = Product::query()->find($productId) ?? throw new InvalidArgumentException('A product on this purchase order no longer exists.');
            if ($variantId !== null) {
                $variant = ProductVariant::query()->where('product_id', $productId)->find($variantId)
                    ?? throw new InvalidArgumentException('A variant on this purchase order does not belong to its product.');
                if (! $variant->is_active) {
                    throw new InvalidArgumentException('A variant on this purchase order is no longer active.');
                }
            }
            if ($product->isVariable() && $variantId === null) {
                throw new InvalidArgumentException('“'.$product->name.'” has variants — pick one.');
            }
            // Same product + variant twice: one line, quantities added.
            $key = $productId.':'.($variantId ?? 0);
            if (isset($clean[$key])) {
                $clean[$key]['quantity'] += $quantity;
                $clean[$key]['line_total'] = $clean[$key]['quantity'] * $clean[$key]['cost_price'];
            } else {
                $clean[$key] = ['product_id' => $productId, 'product_variant_id' => $variantId,
                    'quantity' => $quantity, 'cost_price' => $cost, 'line_total' => $quantity * $cost];
            }
        }

        return array_values($clean);
    }

    /** @param  list<array{product_id: int, product_variant_id: int|null, quantity: int, cost_price: int, line_total: int}>  $lines */
    private function saveLines(PurchaseOrder $order, array $lines): void
    {
        foreach ($lines as $line) {
            (new PurchaseOrderItem)->forceFill(['purchase_order_id' => $order->id] + $line)->save();
        }
    }

    private function refreshTotals(PurchaseOrder $order): void
    {
        $subtotal = (int) $order->items()->sum('line_total');
        $order->forceFill(['subtotal' => $subtotal, 'balance_due' => max(0, $subtotal - $order->total_paid)])->save();
    }
}

<?php

namespace App\Domain\Orders;

use App\Domain\Access\AuditLogger;
use App\Domain\Catalog\Exceptions\InsufficientStock;
use App\Domain\Catalog\Models\Product;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderStatusHistory;
use App\Domain\OrderSync\OrderSync;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The only way to change an order's status.
 *  - enforces the usual next steps (OrderStatus::transitions()); staff can
 *    pass $correction to fix a wrong status (it is only a record),
 *  - "Scheduled" needs a follow-up date (stored in follow_up_at),
 *  - "Returned" asks whether the goods are fine (back to stock) or damaged
 *    (logged as a loss, stock unchanged),
 *  - puts stock back on cancel/return (once), takes it again on re-open,
 *  - keeps customer delivery counters for fraud checks,
 *  - writes status history + audit log, fires OrderStatusChanged after commit.
 */
class OrderStatusService
{
    public function __construct(private StockAllocator $stock, private AuditLogger $audit) {}

    /** @throws InvalidArgumentException|InsufficientStock */
    public const RETURN_CONDITIONS = ['restock', 'damaged'];

    public function transition(Order $order, OrderStatus $to, ?User $by = null, ?string $note = null, bool $correction = false, ?CarbonInterface $followUpAt = null, string $returnCondition = 'restock'): Order
    {
        if (! in_array($returnCondition, self::RETURN_CONDITIONS, true)) {
            throw new InvalidArgumentException('Choose whether the returned goods are fine or damaged.');
        }
        if ($to === OrderStatus::Scheduled && ! $followUpAt) {
            throw new InvalidArgumentException('Pick the date to follow up this order.');
        }

        [$updated, $from] = DB::transaction(function () use ($order, $to, $by, $note, $correction, $followUpAt, $returnCondition) {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if ($from === $to && $to !== OrderStatus::Scheduled) {
                return [$locked, $from];
            }
            // Orders run by EcomDrive (or another order management system) move only by its updates.
            $sync = app(OrderSync::class);
            if (! OrderSync::$applying && $sync->manages($locked)) {
                throw new InvalidArgumentException($sync->lockedMessage());
            }
            if ($from !== $to && ! $correction && ! $from->canTransitionTo($to)) {
                throw new InvalidArgumentException("An order cannot go from “{$from->label()}” to “{$to->label()}”.");
            }

            // Stock
            if ($to->releasesStock() && ! $locked->stock_restored) {
                if ($to === OrderStatus::Returned && $returnCondition === 'damaged') {
                    $this->stock->writeOffReturn($locked);
                    $note = trim('Returned damaged: recorded as a loss, not added to stock. '.($note ?? ''));
                } else {
                    $this->stock->restore($locked, $to === OrderStatus::Returned ? 'return' : 'cancel');
                    if ($to === OrderStatus::Returned) {
                        $note = trim('Returned in good condition: added back to stock. '.($note ?? ''));
                    }
                }
                $this->countSold($locked, -1);
                $locked->stock_restored = true;
                $locked->return_condition = $to === OrderStatus::Returned ? $returnCondition : null;
            } elseif (! $to->releasesStock() && $locked->stock_restored) {
                // Re-opening: take the stock again, unless it never came back (damaged return).
                if ($locked->return_condition !== 'damaged') {
                    $this->stock->deduct($locked, allowBelowZero: $locked->is_preorder);
                }
                $this->countSold($locked, 1);
                $locked->stock_restored = false;
                $locked->return_condition = null;
            }

            // Timestamps
            match ($to) {
                OrderStatus::Confirmed => $locked->confirmed_at ??= now(),
                OrderStatus::Shipped => $locked->shipped_at = now(),
                OrderStatus::Delivered => $locked->delivered_at = now(),
                OrderStatus::Cancelled => $locked->cancelled_at = now(),
                default => null,
            };

            $locked->follow_up_at = $to === OrderStatus::Scheduled ? Carbon::instance($followUpAt) : null;
            if ($to === OrderStatus::Scheduled) {
                $note = trim('Follow up on '.$followUpAt->format('d M Y, h:i A').'. '.($note ?? ''));
            }
            // Snapshot the total at delivery time (L-22): the customer
            // counters must price total_spent at what was delivered, not at
            // whatever the order total is edited to afterwards.
            if ($to === OrderStatus::Delivered) {
                $locked->delivered_total = $locked->total;
            }
            if ($correction && $from !== $to && ! $from->canTransitionTo($to)) {
                $note = trim('Status corrected. '.($note ?? ''));
            }

            $locked->status = $to;
            $locked->save();

            $this->updateCustomerCounters($locked, $from, $to);

            (new OrderStatusHistory)->forceFill([
                'order_id' => $locked->id,
                'from_status' => $from,
                'to_status' => $to,
                'user_id' => $by?->id,
                'note' => $note,
            ])->save();

            if ($by) {
                $this->audit->log('order.status_changed', $locked, ['status' => $from->value], ['status' => $to->value, 'note' => $note]);
            }

            return [$locked, $from];
        });

        if ($from !== $to) {
            OrderStatusChanged::dispatch($updated, $from, $to);
        }

        return $updated;
    }

    /** "Best selling" counts an order once per product while it is a real sale (PlaceOrder adds it). */
    private function countSold(Order $order, int $change): void
    {
        $ids = $order->items()->whereNotNull('product_id')->distinct()->pluck('product_id');
        $query = Product::query()->whereIn('id', $ids);
        $change > 0 ? $query->increment('sold_count') : $query->where('sold_count', '>', 0)->decrement('sold_count');
    }

    private function updateCustomerCounters(Order $order, OrderStatus $from, OrderStatus $to): void
    {
        $customer = Customer::query()->whereKey($order->customer_id)->lockForUpdate()->first();
        if (! $customer) {
            return;
        }

        // Delivered prices total_spent at the total snapshotted when the
        // order was delivered (delivered_total), falling back to the live
        // total for orders delivered before the snapshot existed (L-22).
        $deliveredTotal = $order->delivered_total ?? $order->total;
        $delta = fn (OrderStatus $s, int $sign) => match ($s) {
            OrderStatus::Delivered => ['delivered_count' => $sign, 'total_spent' => $sign * $deliveredTotal],
            OrderStatus::PartialDelivered => ['delivered_count' => $sign],
            OrderStatus::Cancelled, OrderStatus::Fraud => ['cancelled_count' => $sign],
            OrderStatus::Returned, OrderStatus::Returning, OrderStatus::FailedDelivery => ['returned_count' => $sign],
            default => [],
        };

        foreach ([$delta($from, -1), $delta($to, 1)] as $changes) {
            foreach ($changes as $column => $change) {
                $customer->{$column} = max(0, $customer->{$column} + $change);
            }
        }
        $customer->save();
    }
}

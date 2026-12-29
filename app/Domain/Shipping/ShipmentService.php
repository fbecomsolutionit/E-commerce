<?php

namespace App\Domain\Shipping;

use App\Domain\Access\AuditLogger;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\OrderSync\OrderSync;
use App\Domain\Shipping\Couriers\CourierException;
use App\Domain\Shipping\Couriers\CourierProvider;
use App\Domain\Shipping\Couriers\TrackingUpdate;
use App\Domain\Shipping\Enums\ShipmentStatus;
use App\Domain\Shipping\Models\Shipment;
use App\Domain\Shipping\Models\ShipmentEvent;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Books parcels and keeps their status in sync. Courier status changes move
 * the order automatically (picked → Shipped, delivered → Delivered, …) via
 * OrderStatusService, so stock and customer records stay correct.
 */
class ShipmentService
{
    /** Orders in these statuses can be booked. */
    public const BOOKABLE = [OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::ReadyToShip];

    public function __construct(
        private CourierManager $couriers,
        private OrderStatusService $orders,
        private AuditLogger $audit,
    ) {}

    /** @throws CourierException */
    public function book(Order $order, string $courierKey, ?User $by = null): Shipment
    {
        $driver = $this->couriers->driver($courierKey);
        if (! $driver->isConfigured()) {
            throw CourierException::notConfigured($courierKey);
        }

        // 1. Short transaction that only checks the order can be booked — the
        // order row is NOT held across the courier HTTP call (M-3). Two
        // clicks at once can both pass this check; the second one is caught
        // in step 3 by the re-check + the DB guard on active shipments.
        $locked = DB::transaction(function () use ($order) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertBookable($locked);

            return $locked;
        });

        // 2. Book the parcel at the courier OUTSIDE any transaction.
        $result = $driver->book($locked);

        // 3. Persist the shipment in its own transaction. If this fails, the
        // courier already has the parcel — try to cancel it there and log
        // loudly, so it never sits at the courier with no local record.
        try {
            $shipment = DB::transaction(function () use ($locked, $driver, $result, $by) {
                $fresh = Order::query()->whereKey($locked->id)->lockForUpdate()->firstOrFail();
                $this->assertBookable($fresh);

                $shipment = (new Shipment)->forceFill([
                    'order_id' => $fresh->id,
                    'courier' => $driver->key(),
                    'consignment_id' => $result->consignmentId,
                    'tracking_code' => $result->trackingCode,
                    'status' => $result->status,
                    'raw_status' => $result->rawStatus,
                    'cod_amount' => $fresh->amountDue(),
                    'courier_fee' => $result->courierFee,
                    'response' => $result->response,
                    'booked_by' => $by?->id,
                    'booked_at' => now(),
                    'last_synced_at' => now(),
                ]);
                $shipment->save();
                $this->event($shipment, new TrackingUpdate($result->consignmentId, $result->status, $result->rawStatus, now(), 'Booked with '.$driver->label()), 'booking');
                if ($by) {
                    $this->audit->log('shipment.booked', $shipment, [], ['courier' => $driver->key(), 'consignment_id' => $result->consignmentId]);
                }

                return $shipment;
            });
        } catch (Throwable $e) {
            $this->cancelOrphan($driver, $result->consignmentId, $locked);
            throw $e;
        }

        // 4. Move the order to Ready to ship AFTER the shipment is safely
        // stored. If this fails (e.g. an OrderSync race), the parcel is
        // still recorded locally — staff can move the order by hand — so the
        // failure is logged, not thrown as a lost booking.
        try {
            $fresh = Order::query()->whereKey($locked->id)->firstOrFail();
            if ($fresh->status !== OrderStatus::ReadyToShip && $fresh->status->canTransitionTo(OrderStatus::ReadyToShip)) {
                $this->orders->transition($fresh, OrderStatus::ReadyToShip, $by, 'Booked with '.$driver->label().' ('.$result->consignmentId.')');
            }
        } catch (Throwable $e) {
            Log::warning('Shipment booked but the order could not move to Ready to ship', [
                'order' => $locked->order_number, 'consignment_id' => $result->consignmentId, 'error' => $e->getMessage(),
            ]);
        }

        return $shipment;
    }

    /** The checks that must hold before a parcel is booked (run under the order row lock). */
    private function assertBookable(Order $locked): void
    {
        $sync = app(OrderSync::class);
        if ($sync->manages($locked)) {
            throw new CourierException($sync->lockedMessage());
        }
        if (! in_array($locked->status, self::BOOKABLE, true)) {
            throw new CourierException('Only confirmed orders can be sent to a courier (this order is “'.$locked->status->label().'”).');
        }
        if (Shipment::query()->where('order_id', $locked->id)->where('is_active', true)->exists()) {
            throw new CourierException('This order already has a parcel booked.');
        }
    }

    /**
     * A parcel was booked at the courier but its local record could not be
     * saved. Try to cancel it at the courier so it does not ship unseen;
     * log loudly either way — a human must check the courier panel.
     */
    private function cancelOrphan(CourierProvider $driver, string $consignmentId, Order $order): void
    {
        $probe = (new Shipment)->forceFill(['courier' => $driver->key(), 'consignment_id' => $consignmentId]);
        try {
            $driver->cancel($probe);
            Log::error('Shipment record failed after courier booking — parcel cancelled at the courier', [
                'order' => $order->order_number, 'courier' => $driver->key(), 'consignment_id' => $consignmentId,
            ]);
        } catch (Throwable $e) {
            Log::error('Shipment record failed after courier booking — parcel could NOT be cancelled, check the courier panel', [
                'order' => $order->order_number, 'courier' => $driver->key(), 'consignment_id' => $consignmentId,
                'cancel_error' => $e->getMessage(),
            ]);
        }
    }

    /** @return array{booked: int, failed: array<string, string>} */
    public function bookMany(iterable $orders, string $courierKey, ?User $by = null): array
    {
        $booked = 0;
        $failed = [];
        foreach ($orders as $order) {
            try {
                $this->book($order, $courierKey, $by);
                $booked++;
            } catch (CourierException $e) {
                $failed[$order->order_number] = $e->getMessage();
            }
        }

        return ['booked' => $booked, 'failed' => $failed];
    }

    /** Ask the courier for the latest status. @throws CourierException */
    public function sync(Shipment $shipment): Shipment
    {
        $update = $this->couriers->driver($shipment->courier)->track($shipment);
        $this->apply($shipment, $update, 'poll');
        $shipment->forceFill(['last_synced_at' => now()])->save();

        return $shipment->refresh();
    }

    /** @throws CourierException */
    public function cancel(Shipment $shipment, ?User $by = null): void
    {
        $this->couriers->driver($shipment->courier)->cancel($shipment);
        $shipment->forceFill(['status' => ShipmentStatus::Cancelled, 'raw_status' => 'cancelled', 'is_active' => false])->save();
        $this->event($shipment, new TrackingUpdate($shipment->consignment_id, ShipmentStatus::Cancelled, 'cancelled', now(), 'Cancelled by staff'), 'manual');
        $this->audit->log('shipment.cancelled', $shipment);
    }

    /** Apply a status update from a webhook or poll (idempotent). */
    public function apply(Shipment $shipment, TrackingUpdate $update, string $source): void
    {
        if (! $this->event($shipment, $update, $source)) {
            return; // already processed (duplicate webhook)
        }
        if ($update->status === ShipmentStatus::Unknown || $shipment->status === $update->status) {
            if ($update->rawStatus !== null) { // a "where is it now" note keeps the last status word
                $shipment->forceFill(['raw_status' => $update->rawStatus])->save();
            }

            return;
        }

        $shipment->forceFill([
            'status' => $update->status,
            'raw_status' => $update->rawStatus,
            'delivered_at' => in_array($update->status, [ShipmentStatus::Delivered, ShipmentStatus::PartialDelivered], true) ? ($update->occurredAt ?? now()) : $shipment->delivered_at,
            'is_active' => $update->status !== ShipmentStatus::Cancelled,
        ])->save();

        $this->moveOrder($shipment, $update);
    }

    /** Move the order along the allowed path to the status the courier reports. */
    private function moveOrder(Shipment $shipment, TrackingUpdate $update): void
    {
        $target = $update->status->orderStatus();
        if (! $target) {
            return;
        }
        $order = $shipment->order()->first();
        if (! $order || $order->status === $target) {
            return;
        }

        // e.g. Ready to ship → Shipped → Delivered when the first webhook we get is "delivered"
        $path = in_array($target, [OrderStatus::Delivered, OrderStatus::PartialDelivered, OrderStatus::FailedDelivery, OrderStatus::Returning], true)
            ? [OrderStatus::Shipped, $target] : [$target];

        foreach ($path as $step) {
            $order->refresh();
            if ($order->status === $step) {
                continue;
            }
            if (! $order->status->canTransitionTo($step)) {
                Log::info('Courier update not applied to order', ['order' => $order->order_number, 'from' => $order->status->value, 'to' => $step->value]);

                return;
            }
            try {
                $this->orders->transition($order, $step, null, ucfirst($shipment->courier).': '.($update->rawStatus ?? $update->status->value));
            } catch (Throwable $e) {
                Log::warning('Order transition from courier update failed', ['order' => $order->order_number, 'error' => $e->getMessage()]);

                return;
            }
        }
    }

    /** Store an event once (returns false if this exact update was already stored). */
    private function event(Shipment $shipment, TrackingUpdate $update, string $source): bool
    {
        $occurred = $update->occurredAt ?? now();
        $fingerprint = hash('sha256', ($update->rawStatus ?? $update->status->value).'|'.($source === 'poll' ? $update->status->value : $occurred->toIso8601String())
            // Two "where is it now" notes can share a time: their text tells them apart.
            .($update->rawStatus === null && $update->message !== null ? '|'.$update->message : ''));

        try {
            (new ShipmentEvent)->forceFill([
                'shipment_id' => $shipment->id,
                'status' => $update->status,
                'raw_status' => $update->rawStatus,
                'message' => $update->message,
                'source' => $source,
                'fingerprint' => $fingerprint,
                'occurred_at' => $occurred,
            ])->save();
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }
}

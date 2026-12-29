<?php

namespace App\Domain\Shipping\Couriers;

use App\Domain\Orders\Models\Order;
use App\Domain\Shipping\Enums\ShipmentStatus;
use App\Domain\Shipping\Models\Shipment;
use App\Domain\Support\Phone;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * RedX Courier merchant OpenAPI (redx.com.bd/developer-api).
 * Auth: ONE API access token (JWT from the merchant panel, Developer / API
 * section), sent as `API-ACCESS-TOKEN: Bearer <token>` on every request.
 * There is no separate key + secret pair and no password login.
 * Base URL is v1.0.0-beta on both servers (production openapi.redx.com.bd,
 * sandbox sandbox.redx.com.bd). A pickup store ID is optional when booking:
 * without one RedX uses the merchant's default pickup location.
 * Money in whole taka, weight in grams. Webhook: RedX POSTs parcel updates
 * to the callback URL configured in its merchant panel; the URL token in
 * our webhook URL already authenticates the call (see
 * CourierWebhookController), so verifyWebhook() needs no extra check.
 * Cancel works through the API (PATCH /parcels, status → cancelled).
 */
class RedXCourier implements CourierProvider
{
    private const LIVE = 'https://openapi.redx.com.bd/v1.0.0-beta';

    private const SANDBOX = 'https://sandbox.redx.com.bd/v1.0.0-beta';

    /** @param array{api_token?: ?string, store_id?: ?string, sandbox?: bool} $config */
    public function __construct(private readonly array $config = []) {}

    public function key(): string
    {
        return 'redx';
    }

    public function label(): string
    {
        return 'RedX';
    }

    /** The API token is saved (enough to test the connection and list stores). */
    public function hasLogin(): bool
    {
        return filled($this->config['api_token'] ?? null);
    }

    /** Ready to book: the API token. A pickup store is optional (RedX then uses the default). */
    public function isConfigured(): bool
    {
        return $this->hasLogin();
    }

    public function capabilities(): array
    {
        return ['book', 'track', 'cancel', 'webhook'];
    }

    public function isSandbox(): bool
    {
        return (bool) ($this->config['sandbox'] ?? false);
    }

    private function base(): string
    {
        return $this->isSandbox() ? self::SANDBOX : self::LIVE;
    }

    private function http(): PendingRequest
    {
        if (! $this->isConfigured()) {
            throw CourierException::notConfigured('redx');
        }

        return Http::baseUrl($this->base())->acceptJson()->asJson()->timeout(20)->connectTimeout(5)
            ->withHeaders(['API-ACCESS-TOKEN' => 'Bearer '.(string) $this->config['api_token']]);
    }

    private function call(callable $request): Response
    {
        try {
            $response = $request($this->http());
        } catch (ConnectionException) {
            throw new CourierException('Could not reach RedX. Please try again in a few minutes.');
        }
        if ($response->status() === 401) {
            throw new CourierException('RedX refused the API token. Check the token in Settings → Couriers (RedX merchant panel → Developer / API).');
        }
        if ($response->status() === 429) {
            throw new CourierException('RedX is getting too many requests. Please wait a minute and try again.');
        }
        if ($response->serverError()) {
            throw new CourierException('RedX had a problem on its side (HTTP '.$response->status().'). Please try again later.');
        }

        return $response;
    }

    /**
     * The merchant's pickup stores, so staff can choose one.
     *
     * @return list<array{id: int, name: string, address: string, active: bool, default: bool}>
     */
    public function stores(): array
    {
        $response = $this->call(fn (PendingRequest $http) => $http->get('/pickup/stores'));
        if (! $response->successful()) {
            throw new CourierException('RedX could not list your pickup stores: '.$this->reason($response));
        }

        return collect((array) $response->json('pickup_stores', []))
            ->filter(fn ($s) => is_array($s) && isset($s['id']))
            ->map(fn (array $s) => [
                'id' => (int) $s['id'],
                'name' => (string) ($s['name'] ?? 'Store '.$s['id']),
                'address' => (string) ($s['address'] ?? ''),
                'active' => true,
                'default' => false,
            ])->values()->all();
    }

    public function testConnection(): string
    {
        $stores = $this->stores();
        $chosen = (int) ($this->config['store_id'] ?? 0);
        $list = collect($stores)->map(fn ($s) => $s['name'].' (ID '.$s['id'].')'.($s['id'] === $chosen ? ' ✓' : ''))->implode(', ');

        return 'Connected'.($this->isSandbox() ? ' to the RedX sandbox' : '').'. Pickup stores: '.($list ?: 'none yet: create one in the RedX merchant panel')
            .($chosen && ! collect($stores)->contains('id', $chosen) ? '. The saved store ID '.$chosen.' is not one of them.' : '.');
    }

    public function book(Order $order): BookingResult
    {
        $order->loadMissing('items');
        $name = trim((string) $order->shipping_name);
        if (mb_strlen($name) < 3) {
            throw new CourierException('RedX needs the customer name to be at least 3 letters. Edit the order’s name first.');
        }
        $address = collect([$order->shipping_address, $order->thana_name, $order->district_name])->filter()->implode(', ');
        $quantity = max(1, (int) $order->items->sum('quantity'));
        $area = $this->areaFor($order);

        // Limits from RedX's docs: phone in 01XXXXXXXXX form, weight in grams
        // (their example parcel is 500 g), money in whole taka.
        $response = $this->call(fn (PendingRequest $http) => $http->post('/parcel', array_filter([
            'customer_name' => Str::limit($name, 100, ''),
            'customer_phone' => Phone::normalize($order->shipping_phone) ?? (string) $order->shipping_phone,
            'delivery_area' => $area['name'] ?? $order->district_name ?? $order->thana_name ?? '',
            'delivery_area_id' => $area['id'] ?? null,
            'customer_address' => Str::limit($address, 490, ''),
            'merchant_invoice_id' => $order->order_number,
            'cash_collection_amount' => (int) round($order->amountDue() / 100),
            'parcel_weight' => max(500, $quantity * 500),
            'value' => (int) round($order->subtotal / 100),
            'instruction' => Str::limit((string) $order->customer_note, 200, ''),
            'pickup_store_id' => filled($this->config['store_id'] ?? null) ? (int) $this->config['store_id'] : null,
            'parcel_details_json' => $order->items->map(fn ($i) => [
                'name' => Str::limit((string) $i->name, 100, ''),
                'category' => 'general',
                'value' => (int) round($i->line_total / 100),
            ])->values()->all(),
        ], fn ($v) => $v !== '' && $v !== null)));

        $trackingId = (string) ($response->json('tracking_id') ?? '');
        if (! $response->successful() || $trackingId === '') {
            throw new CourierException('RedX could not book this parcel: '.$this->reason($response));
        }

        // The booking reply carries no charge or status; one info call fills both in.
        $fee = null;
        $status = ShipmentStatus::Pending;
        $rawStatus = 'created';
        try {
            $info = $this->call(fn (PendingRequest $http) => $http->get('/parcel/info/'.rawurlencode($trackingId)));
            $parcel = (array) $info->json('parcel', []);
            if ($info->successful() && $parcel !== []) {
                $fee = isset($parcel['charge']) ? (int) round((float) $parcel['charge'] * 100) : null;
                $rawStatus = (string) ($parcel['status'] ?? 'created');
                $status = self::mapRedxStatus($rawStatus);
            }
        } catch (CourierException) {
            // Booking already succeeded; the fee and status sync on the next check.
        }

        return new BookingResult(
            consignmentId: $trackingId,
            trackingCode: $trackingId,
            status: $status,
            rawStatus: $rawStatus,
            courierFee: $fee,
            response: ['tracking_id' => $trackingId],
        );
    }

    public function track(Shipment $shipment): TrackingUpdate
    {
        $response = $this->call(fn (PendingRequest $http) => $http->get('/parcel/info/'.rawurlencode((string) $shipment->consignment_id)));
        if (! $response->successful()) {
            throw new CourierException('RedX status check failed: '.$this->reason($response));
        }
        $parcel = (array) $response->json('parcel', []);
        $raw = (string) ($parcel['status'] ?? '');

        return new TrackingUpdate($shipment->consignment_id, self::mapRedxStatus($raw), $raw !== '' ? $raw : null, now());
    }

    public function cancel(Shipment $shipment): void
    {
        $response = $this->call(fn (PendingRequest $http) => $http->patch('/parcels', [
            'entity_type' => 'parcel-tracking-id',
            'entity_id' => (string) $shipment->consignment_id,
            'update_details' => [
                'property_name' => 'status',
                'new_value' => 'cancelled',
                'reason' => 'Cancelled by the shop',
            ],
        ]));
        if (! $response->successful() || $response->json('success') !== true) {
            throw new CourierException('RedX could not cancel this parcel: '.$this->reason($response));
        }
    }

    /** RedX's reason in plain words: 422 lists each rejected field. */
    private function reason(Response $response): string
    {
        $errors = $response->json('errors');
        if (is_array($errors) && $errors !== []) {
            return Str::limit(collect($errors)
                ->map(fn ($m, $field) => str_replace('_', ' ', (string) $field).': '.(is_array($m) ? implode(' ', $m) : $m))
                ->implode('; '), 240);
        }

        return Str::limit((string) ($response->json('message') ?: 'HTTP '.$response->status()), 240);
    }

    /**
     * RedX delivery area for this order: the thana's area when RedX knows it,
     * else the first area of the district, else nothing (RedX treats the area
     * fields as optional and routes on the address). Cached a day per district.
     *
     * @return array{id: int, name: string}|[]
     */
    private function areaFor(Order $order): array
    {
        $district = trim((string) ($order->district_name ?? ''));
        if ($district === '') {
            return [];
        }
        $areas = Cache::remember('redx:areas:'.md5(mb_strtolower($district)), now()->addDay(), function () use ($district) {
            try {
                $response = $this->call(fn (PendingRequest $http) => $http->get('/areas', ['district_name' => $district]));

                return $response->successful() ? (array) $response->json('areas', []) : [];
            } catch (CourierException) {
                return [];
            }
        });
        $areas = array_values(array_filter($areas, fn ($a) => is_array($a) && isset($a['id'], $a['name'])));
        if ($areas === []) {
            return [];
        }
        $thana = mb_strtolower(trim((string) ($order->thana_name ?? '')));
        $norm = fn (string $s): string => (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower($s));
        $match = $thana !== '' ? collect($areas)->first(fn (array $a) => str_contains($norm((string) $a['name']), $norm($thana)) || str_contains($norm($thana), $norm((string) $a['name']))) : null;
        $area = $match ?? $areas[0];

        return ['id' => (int) $area['id'], 'name' => (string) $area['name']];
    }

    public function verifyWebhook(Request $request): bool
    {
        // The random token in the webhook URL already authenticates the call
        // (CourierWebhookController checks it); RedX sends no signature header.
        return true;
    }

    public function parseWebhook(Request $request): array
    {
        $trackingId = $request->input('tracking_number');
        $status = $request->input('status');
        if (! is_string($trackingId) || $trackingId === '' || ! is_string($status) || $status === '') {
            return [];
        }
        $message = $request->input('message_en') ?? $request->input('message_bn');
        $message = is_string($message) && trim($message) !== '' ? Str::limit(trim($message), 200, '') : null;

        return [new TrackingUpdate(
            consignmentId: $trackingId,
            status: self::mapRedxStatus($status),
            rawStatus: Str::limit($status, 60, ''),
            occurredAt: $this->time($request->input('timestamp')),
            message: $message,
            invoice: is_string($request->input('invoice_number')) ? $request->input('invoice_number') : null,
        )];
    }

    public function webhookResponseHeaders(): array
    {
        return [];
    }

    /**
     * RedX's own status words (webhook table + parcel info) to our one status.
     * Anything else falls back to the shared courier-text mapping.
     */
    public static function mapRedxStatus(?string $raw): ShipmentStatus
    {
        $s = strtolower(str_replace([' ', '-'], '_', (string) $raw));

        return match (true) {
            $s === '' => ShipmentStatus::Unknown,
            str_contains($s, 'cancel') => ShipmentStatus::Cancelled,
            str_contains($s, 'partial') => ShipmentStatus::PartialDelivered,
            str_contains($s, 'return') => ShipmentStatus::Returned,
            $s === 'delivered' || str_ends_with($s, '_delivered') || str_contains($s, 'delivered') && ! str_contains($s, 'fail') => ShipmentStatus::Delivered,
            str_contains($s, 'delivery_in_progress') || str_contains($s, 'out_for_delivery') || str_contains($s, 'assigned_for_delivery') || str_contains($s, 'dispatched') => ShipmentStatus::OutForDelivery,
            str_contains($s, 'ready_for_delivery') => ShipmentStatus::InTransit,
            str_contains($s, 'hold') => ShipmentStatus::OnHold,
            str_contains($s, 'picked') && ! str_contains($s, 'fail') => ShipmentStatus::Picked,
            str_contains($s, 'pickup') || str_contains($s, 'created') || str_contains($s, 'pending') => ShipmentStatus::Pending,
            $s === 'paid' || str_contains($s, 'area_change') => ShipmentStatus::Unknown,
            default => ShipmentStatus::fromCourierText($raw),
        };
    }

    private function time(mixed $value): Carbon
    {
        try {
            return is_string($value) && $value !== '' ? Carbon::parse($value) : now();
        } catch (\Throwable) {
            return now();
        }
    }
}

<?php

namespace App\Livewire\Admin\Pos;

use App\Domain\Access\Permission as P;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderStatusHistory;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Payments\Models\Payment;
use App\Domain\Promotions\PricingEngine;
use App\Domain\Support\Money;
use App\Domain\Support\Phone;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * POS — fast in-store selling at the counter.
 *
 * - Search by name or SKU, or scan a barcode: a scanner types the code like a
 *   keyboard, so scanning is just the code + Enter in the scan box. The code
 *   is matched against product and variant SKUs (the shop's barcodes).
 * - The sale becomes a normal order through PlaceOrder (source "pos"), so
 *   prices are re-read from the catalog and stock is taken out by
 *   StockAllocator → InventoryService, exactly like an online order. No
 *   stock logic is re-implemented here.
 * - Walk-in sale, so there is no delivery charge and the goods leave with
 *   the customer: cash or bKash (manual Send Money) is taken at the counter,
 *   the order is marked paid, and it walks Pending → Confirmed → Ready to
 *   ship → Shipped → Delivered through the normal status workflow.
 * - The 80 mm receipt is the shop's existing print: the completed sale links
 *   to the invoices print page with design "sticker-pos".
 * - Hold / resume keeps unfinished sales in the staff member's session
 *   (not the database — a held sale is not an order yet).
 * - Day-close is today's POS orders only: cash in the drawer is the cash
 *   sales total (tendered minus change is the sale total).
 *
 * Online only: there is no offline queue or service worker here. If the
 * internet drops, the terminal cannot take a sale — that is out of scope
 * for this build, not a hidden limitation.
 */
#[Layout('layouts::admin')]
#[Title('POS — দোকানে বিক্রি')]
class Terminal extends Component
{
    #[Locked]
    public string $checkoutToken = '';

    /** @var array<int, array{product_id: int, variant_id: int|null, quantity: int}> */
    public array $items = [];

    public string $query = '';

    public string $scan = '';

    public string $name = 'Walk-in customer';

    public string $phone = '';

    /** cash | bkash (manual Send Money — no new gateway is built here). */
    public string $payMethod = 'cash';

    /** Cash handed over, in taka. */
    public string $tendered = '';

    /** bKash TrxID, and the number the customer sent from (optional). */
    public string $trxId = '';

    public string $senderNumber = '';

    /** A discount the staff member gives by hand, in taka (needs "Give staff discounts"). */
    public string $staffDiscount = '';

    public ?string $error = null;

    public ?string $notice = null;

    /** The sale that just completed (for the receipt link). */
    public ?int $completedOrderId = null;

    public ?string $completedOrderNumber = null;

    public int $completedChange = 0;

    /** Memoized cart-line resolution for this request (L-8). */
    private ?\Illuminate\Support\Collection $resolvedLinesCache = null;

    private string $resolvedLinesKey = '';

    public function mount(): void
    {
        $this->authorize(P::CreateOrders->value);
        $this->checkoutToken = (string) Str::uuid();
    }

    /** Barcode scan: the scanner types the code and sends Enter. */
    public function scan(): void
    {
        $this->authorize(P::CreateOrders->value);
        $code = trim($this->scan);
        $this->scan = '';
        $this->error = null;
        $this->notice = null;
        if ($code === '') {
            return;
        }

        // A variant's SKU first (the code printed on the item), then a product SKU.
        $variant = ProductVariant::query()->whereRaw('LOWER(sku) = ?', [mb_strtolower($code)])->first();
        if ($variant) {
            $this->addItem($variant->product_id, $variant->id);

            return;
        }
        $product = Product::query()->whereRaw('LOWER(sku) = ?', [mb_strtolower($code)])->first();
        if ($product) {
            if ($product->isVariable()) {
                $this->query = $product->name;
                $this->notice = '“'.$product->name.'” has variants — pick one below.';

                return;
            }
            $this->addItem($product->id, null);

            return;
        }
        $this->error = 'No product with barcode “'.$code.'”. Check the code or search by name.';
    }

    public function addItem(int $productId, ?int $variantId = null): void
    {
        $this->authorize(P::CreateOrders->value);
        $this->error = null;
        $this->notice = null;
        foreach ($this->items as $i => $item) {
            if ($item['product_id'] === $productId && $item['variant_id'] === $variantId) {
                $this->items[$i]['quantity'] = min(CartService::MAX_QUANTITY, $this->items[$i]['quantity'] + 1);

                return;
            }
        }
        $this->items[] = ['product_id' => $productId, 'variant_id' => $variantId, 'quantity' => 1];
    }

    public function setQuantity(int $index, int $quantity): void
    {
        $this->authorize(P::CreateOrders->value);
        if (! isset($this->items[$index])) {
            return;
        }
        $quantity = max(1, min(CartService::MAX_QUANTITY, $quantity));
        $this->items[$index]['quantity'] = $quantity;
    }

    public function removeItem(int $index): void
    {
        $this->authorize(P::CreateOrders->value);
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function clearSale(): void
    {
        $this->authorize(P::CreateOrders->value);
        $this->items = [];
        $this->query = '';
        $this->scan = '';
        $this->tendered = '';
        $this->trxId = '';
        $this->senderNumber = '';
        $this->staffDiscount = '';
        $this->error = null;
        $this->notice = null;
    }

    /** Park this sale and start a fresh one; it waits in the session until resumed. */
    public function holdSale(): void
    {
        $this->authorize(P::CreateOrders->value);
        if ($this->items === []) {
            $this->error = 'Nothing to hold — the cart is empty.';

            return;
        }
        $holds = session('pos.holds', []);
        $holds[] = [
            'id' => (string) Str::uuid(),
            'label' => $this->cartLabel(),
            'items' => $this->items,
            'name' => $this->name,
            'phone' => $this->phone,
            'saved_at' => now()->toDateTimeString(),
        ];
        session(['pos.holds' => $holds]);
        $this->clearSale();
        $this->notice = 'Sale held. Resume it from “Held sales” below.';
    }

    public function resumeHold(string $id): void
    {
        $this->authorize(P::CreateOrders->value);
        $holds = collect(session('pos.holds', []));
        $hold = $holds->firstWhere('id', $id);
        if (! $hold) {
            return;
        }
        $this->items = $hold['items'];
        $this->name = $hold['name'] ?? 'Walk-in customer';
        $this->phone = $hold['phone'] ?? '';
        session(['pos.holds' => $holds->reject(fn ($h) => $h['id'] === $id)->values()->all()]);
        $this->notice = 'Held sale resumed.';
    }

    public function deleteHold(string $id): void
    {
        $this->authorize(P::CreateOrders->value);
        $holds = collect(session('pos.holds', []))->reject(fn ($h) => $h['id'] === $id)->values()->all();
        session(['pos.holds' => $holds]);
    }

    /** Take the money and finish the sale. */
    public function complete(PlaceOrder $placeOrder, OrderStatusService $statuses): void
    {
        $this->authorize(P::CreateOrders->value);
        $this->error = null;
        $this->notice = null;

        $totals = $this->totals();
        $total = $totals['total'];

        $this->validate([
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')],
            'items.*.variant_id' => ['nullable', 'integer', Rule::exists('product_variants', 'id')],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.CartService::MAX_QUANTITY],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', fn ($a, $v, $fail) => Phone::isValid($v) ? null : $fail('Enter a valid Bangladeshi mobile number.')],
            'payMethod' => ['required', Rule::in(['cash', 'bkash'])],
            'tendered' => ['nullable', 'regex:/^\d{1,6}(\.\d{1,2})?$/'],
            'trxId' => ['nullable', 'string', 'max:40'],
            'senderNumber' => ['nullable', fn ($a, $v, $fail) => $v === '' || $v === null || Phone::isValid($v) ? null : $fail('Enter a valid Bangladeshi mobile number.')],
            'staffDiscount' => ['nullable', 'regex:/^\d{1,6}(\.\d{1,2})?$/'],
        ], ['items.required' => 'Add at least one product.']);
        if ($this->staffDiscount !== '' && Money::toPoisha($this->staffDiscount) > 0 && ! auth()->user()->can(P::GiveDiscounts->value)) {
            $this->addError('staffDiscount', 'You may not give discounts on orders.');

            return;
        }
        $tendered = $this->payMethod === 'cash' ? Money::toPoisha($this->tendered) : 0;
        if ($this->payMethod === 'cash' && $tendered < $total) {
            $this->addError('tendered', 'Cash received is less than the total ('.Money::format($total).').');

            return;
        }
        if ($this->payMethod === 'bkash' && trim($this->trxId) === '') {
            $this->addError('trxId', 'Enter the bKash TrxID the customer paid with.');

            return;
        }

        try {
            $order = $placeOrder->handle(new OrderRequest(
                checkoutToken: $this->checkoutToken,
                items: array_map(fn ($i) => ['product_id' => (int) $i['product_id'], 'variant_id' => $i['variant_id'] ? (int) $i['variant_id'] : null, 'quantity' => (int) $i['quantity']], $this->items),
                name: trim($this->name),
                phone: (string) Phone::normalize($this->phone),
                address: 'POS — দোকানে বিক্রি',
                districtId: null,
                thanaId: null,
                note: null,
                paymentMethod: $this->payMethod === 'cash' ? 'cod' : 'manual',
                source: 'pos',
                createdBy: auth()->id(),
                deliveryChargeOverride: 0,
                staffDiscount: $this->staffDiscount !== '' ? Money::toPoisha($this->staffDiscount) : 0,
            ));
        } catch (CheckoutException $e) {
            $this->error = $e->getMessage();

            return;
        }

        // The payment is recorded against the order's ACTUAL total, not the
        // display-time total (M-6): PlaceOrder re-prices server-side and can
        // differ (price edited, flash-sale units exhausted, discount clamp).
        $actualTotal = (int) $order->refresh()->total;
        if ($this->payMethod === 'cash' && $tendered < $actualTotal) {
            $this->error = 'Order '.$order->order_number.' was created, but the cash received ('.Money::format($tendered)
                .') is less than its actual total ('.Money::format($actualTotal).'). Take the remaining '
                .Money::format($actualTotal - $tendered).' before handing the goods over — the order is still unpaid.';

            return;
        }
        $change = $this->payMethod === 'cash' ? $tendered - $actualTotal : 0;

        // The money and the handover, in one transaction: if any step fails the
        // order stays as PlaceOrder left it (Pending, unpaid) and staff see the
        // message instead of a half-finished sale.
        try {
            DB::transaction(function () use ($order, $statuses, $actualTotal, $tendered, $change) {
                $order->forceFill(['paid_amount' => $actualTotal, 'payment_status' => 'paid'])->save();

                if ($this->payMethod === 'bkash') {
                    // The TrxID is the record: unique per gateway, so the same
                    // payment cannot be entered twice for two sales.
                    (new Payment)->forceFill([
                        'order_id' => $order->id,
                        'gateway' => 'manual',
                        'purpose' => 'full',
                        'attempt_id' => 'POS'.$order->id.'T'.strtoupper(Str::random(10)),
                        'amount' => $actualTotal,
                        'currency' => 'BDT',
                        'status' => 'paid',
                        'gateway_trx_id' => trim($this->trxId),
                        'payer_account' => ($sender = Phone::normalize($this->senderNumber)) ? $sender : null,
                        'verified_at' => now(),
                    ])->save();
                    $note = 'POS: bKash received at the counter '.Money::format($actualTotal).' (TrxID '.trim($this->trxId).').';
                } else {
                    $note = 'POS: cash received at the counter '.Money::format($tendered).', change '.Money::format($change).'.';
                }
                (new OrderStatusHistory)->forceFill([
                    'order_id' => $order->id,
                    'from_status' => $order->status,
                    'to_status' => $order->status,
                    'user_id' => auth()->id(),
                    'note' => $note,
                ])->save();

                // The goods leave with the customer: walk the normal workflow
                // to Delivered (each step writes its own history line).
                $note = 'POS sale — handed over at the counter';
                foreach ([OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::Shipped, OrderStatus::Delivered] as $to) {
                    $statuses->transition($order->refresh(), $to, auth()->user(), $note);
                }
            });
        } catch (UniqueConstraintViolationException) {
            $this->error = 'Order '.$order->order_number.' was created, but the bKash TrxID “'.trim($this->trxId).'” was already used on another order. Check the order before taking the money again.';

            return;
        } catch (\Throwable $e) {
            report($e);
            $this->error = 'Order '.$order->order_number.' was created, but the payment could not be recorded: '.$e->getMessage().' Check the order before taking the money again.';

            return;
        }

        $this->completedOrderId = $order->id;
        $this->completedOrderNumber = $order->order_number;
        $this->completedChange = $change;
        $this->checkoutToken = (string) Str::uuid();
        $this->clearSale();
        $this->notice = 'Sale complete — '.$order->order_number.'. Print the receipt below.';
    }

    public function dismissCompleted(): void
    {
        $this->completedOrderId = null;
        $this->completedOrderNumber = null;
        $this->completedChange = 0;
    }

    private function cartLabel(): string
    {
        $first = $this->items[0] ?? null;
        if (! $first) {
            return 'Empty sale';
        }
        $product = Product::query()->find($first['product_id']);

        return ($product?->name ?? 'Sale').' · '.count($this->items).' item'.(count($this->items) > 1 ? 's' : '');
    }

    /**
     * The cart's priced lines, resolved ONCE per request and shared between
     * totals() and render() (L-8). Keyed by the cart contents, so any change
     * to the cart re-resolves on the next call.
     *
     * @return \Illuminate\Support\Collection<int, array{index: int, line: mixed}>
     */
    private function resolvedLines(): \Illuminate\Support\Collection
    {
        $key = md5(json_encode($this->items));
        if ($this->resolvedLinesCache !== null && $this->resolvedLinesKey === $key) {
            return $this->resolvedLinesCache;
        }
        $lines = collect($this->items)->map(function ($item, $index) {
            $product = Product::query()->with(['bundleItems.component', 'bundleItems.componentVariant'])->find($item['product_id']);
            $variant = $item['variant_id'] ? ProductVariant::query()->find($item['variant_id']) : null;

            return $product ? ['index' => $index, 'line' => CartService::price($product, $variant, max(1, (int) $item['quantity']))] : null;
        })->filter()->values();
        $this->resolvedLinesCache = $lines;
        $this->resolvedLinesKey = $key;

        return $lines;
    }

    /**
     * Display totals. Priced the same way the admin order form prices: catalog
     * prices via CartService, offers via PricingEngine. PlaceOrder re-runs the
     * same pricing when the sale is saved; delivery is always ৳0 at the counter.
     *
     * @return array{subtotal: int, discount: int, staffDiscount: int, total: int}
     */
    private function totals(): array
    {
        $lines = $this->resolvedLines()->map(fn (array $r) => $r['line']);
        $subtotal = (int) $lines->sum(fn ($l) => $l->total());
        $quote = $lines->isNotEmpty()
            ? app(PricingEngine::class)->quote($lines->values(), null, Phone::normalize($this->phone))
            : null;
        $discount = (int) ($quote->discountTotal ?? 0);
        $staffDiscount = $this->staffDiscount !== '' && preg_match('/^\d{1,6}(\.\d{1,2})?$/', $this->staffDiscount)
            ? min(Money::toPoisha($this->staffDiscount), max(0, $subtotal - $discount)) : 0;

        return ['subtotal' => $subtotal, 'discount' => $discount, 'staffDiscount' => $staffDiscount,
            'total' => max(0, $subtotal - $discount - $staffDiscount)];
    }

    public function render(): View
    {
        // Cart lines come from the same once-per-request resolution as
        // totals() (L-8) — no second round of per-item queries.
        $lines = $this->resolvedLines();

        // Product search: name or SKU. A variable product shows one row per
        // active variant, so the right size/colour lands in the cart directly.
        $results = [];
        $q = trim($this->query);
        if (mb_strlen($q) >= 2) {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $products = Product::query()
                ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('sku', 'like', $like))
                ->orderBy('name')->limit(10)->get();
            foreach ($products as $product) {
                if ($product->isVariable()) {
                    foreach ($product->variants()->where('is_active', true)->orderBy('title')->get() as $variant) {
                        $results[] = ['product' => $product, 'variant' => $variant];
                    }
                } else {
                    $results[] = ['product' => $product, 'variant' => null];
                }
            }
            $results = array_slice($results, 0, 8);
        }

        // Day-close: today's POS sales only (Asia/Dhaka, the app timezone).
        $today = Order::query()->where('source', 'pos')->whereDate('placed_at', today());
        $day = [
            'count' => (clone $today)->count(),
            'total' => (int) (clone $today)->sum('total'),
            'cash' => (int) (clone $today)->where('payment_method', 'cod')->sum('total'),
            'bkash' => (int) (clone $today)->where('payment_method', 'manual')->sum('total'),
        ];

        return view('livewire.admin.pos.terminal', [
            'lines' => $lines,
            'totals' => $this->totals(),
            'results' => $results,
            'canDiscount' => auth()->user()->can(P::GiveDiscounts->value),
            'holds' => session('pos.holds', []),
            'day' => $day,
            'receiptUrl' => $this->completedOrderId
                ? route('admin.orders.invoices', ['ids' => $this->completedOrderId, 'type' => 'sticker', 'design' => 'sticker-pos'])
                : null,
        ]);
    }
}

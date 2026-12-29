<?php

namespace App\Livewire\Admin\Purchasing;

use App\Domain\Access\Permission as P;
use App\Domain\Accounts\Models\CashAccount;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\PurchaseService;
use App\Domain\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Purchase orders: what the shop bought, from which supplier, at what cost —
 * and what it still owes for it (total_paid / balance_due on the order).
 *
 * - Draft → Received: receiving puts every line into stock through
 *   InventoryService (reason "restock", this purchase as the reference).
 *   A received order cannot be received twice, so stock cannot double.
 * - Draft → Cancelled: only while nothing has arrived.
 * - Paying the supplier down only moves total_paid / balance_due on the
 *   purchase itself. There is no due ledger here (another build owns that).
 */
#[Layout('layouts::admin')]
#[Title('Purchase orders')]
class Purchases extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $supplier = '';

    #[Url(except: '')]
    public string $status = '';

    /** The order whose items are shown under its row. */
    public ?int $expanded = null;

    public bool $forming = false;

    #[Locked]
    public ?int $purchaseId = null;

    public string $supplierId = '';

    public string $note = '';

    /** @var array<int, array{key: string, product_id: int, variant_id: int|null, quantity: int, cost: string}> */
    public array $formItems = [];

    public string $productQuery = '';

    #[Locked]
    public ?int $confirmReceive = null;

    #[Locked]
    public ?int $confirmCancel = null;

    #[Locked]
    public ?int $paying = null;

    public string $payAmount = '';

    /** Cash account the supplier is paid from (M-9). Set by the pay form; null = no cash movement recorded. */
    public ?int $payAccountId = null;

    public ?string $error = null;

    public function mount(): void
    {
        $this->authorize(P::ManageInventory->value);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'supplier', 'status'], true)) {
            $this->resetPage();
        }
        // Picking a variant fills in that variant's buying price.
        if (preg_match('/^formItems\.(\d+)\.variant_id$/', $property, $m)) {
            $i = (int) $m[1];
            $row = $this->formItems[$i] ?? null;
            if ($row && $row['variant_id']) {
                $variant = ProductVariant::query()->find((int) $row['variant_id']);
                if ($variant) {
                    $this->formItems[$i]['cost'] = self::taka($variant->cost_price ?? 0);
                }
            }
        }
    }

    public function create(): void
    {
        $this->authorize(P::ManageInventory->value);
        $this->reset(['purchaseId', 'supplierId', 'note', 'formItems', 'productQuery']);
        $this->error = null;
        $this->forming = true;
    }

    public function edit(int $id): void
    {
        $this->authorize(P::ManageInventory->value);
        $order = PurchaseOrder::query()->with('items')->findOrFail($id);
        if (! $order->isDraft()) {
            $this->error = 'Only a draft purchase order can be changed.';

            return;
        }
        $this->purchaseId = $order->id;
        $this->supplierId = (string) $order->supplier_id;
        $this->note = (string) $order->note;
        $this->formItems = $order->items->map(fn ($item) => [
            'key' => (string) Str::uuid(),
            'product_id' => $item->product_id,
            'variant_id' => $item->product_variant_id,
            'quantity' => $item->quantity,
            'cost' => self::taka($item->cost_price),
        ])->all();
        $this->productQuery = '';
        $this->error = null;
        $this->forming = true;
    }

    public function cancelForm(): void
    {
        $this->forming = false;
        $this->confirmReceive = null;
        $this->confirmCancel = null;
        $this->paying = null;
    }

    /** Add a product to the draft (same product + variant twice = more quantity). */
    public function addProduct(int $productId): void
    {
        $this->authorize(P::ManageInventory->value);
        $product = Product::query()->findOrFail($productId);
        foreach ($this->formItems as $i => $row) {
            if ($row['product_id'] === $productId && $row['variant_id'] === null && ! $product->isVariable()) {
                $this->formItems[$i]['quantity'] = min(10000, $row['quantity'] + 1);

                return;
            }
        }
        $this->formItems[] = [
            'key' => (string) Str::uuid(),
            'product_id' => $productId,
            'variant_id' => null,
            'quantity' => 1,
            'cost' => self::taka($product->cost_price ?? 0),
        ];
        $this->productQuery = '';
    }

    public function removeFormItem(int $index): void
    {
        unset($this->formItems[$index]);
        $this->formItems = array_values($this->formItems);
    }

    public function save(PurchaseService $service): void
    {
        $this->authorize(P::ManageInventory->value);
        $this->error = null;
        // A select with no variant sends "" — normalise it to null first.
        foreach ($this->formItems as $i => $row) {
            if (empty($row['variant_id'])) {
                $this->formItems[$i]['variant_id'] = null;
            }
        }
        $this->validate([
            'supplierId' => ['required', 'integer', Rule::exists('suppliers', 'id')],
            'note' => ['nullable', 'string', 'max:1000'],
            'formItems' => ['required', 'array', 'min:1', 'max:100'],
            'formItems.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')],
            'formItems.*.variant_id' => ['nullable', 'integer', Rule::exists('product_variants', 'id')],
            'formItems.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'formItems.*.cost' => ['required', 'regex:/^\d{1,7}(\.\d{1,2})?$/'],
        ], ['formItems.required' => 'Add at least one product.']);

        $lines = array_map(fn ($row) => [
            'product_id' => (int) $row['product_id'],
            'product_variant_id' => $row['variant_id'] ? (int) $row['variant_id'] : null,
            'quantity' => (int) $row['quantity'],
            'cost_price' => Money::toPoisha($row['cost']),
        ], $this->formItems);

        try {
            if ($this->purchaseId) {
                $order = PurchaseOrder::query()->findOrFail($this->purchaseId);
                $service->updateDraft($order, Supplier::query()->findOrFail((int) $this->supplierId), $lines, trim($this->note) ?: null);
                $message = 'Purchase order '.$order->po_number.' updated.';
            } else {
                $order = $service->create(Supplier::query()->findOrFail((int) $this->supplierId), $lines, trim($this->note) ?: null, auth()->id());
                $message = 'Purchase order '.$order->po_number.' created as a draft.';
            }
        } catch (InvalidArgumentException $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->forming = false;
        session()->flash('status', $message);
    }

    public function askReceive(int $id): void
    {
        $this->authorize(P::ManageInventory->value);
        $this->confirmReceive = $id;
    }

    /** Goods arrived: stock goes up, the order becomes "received". */
    public function receive(PurchaseService $service): void
    {
        $this->authorize(P::ManageInventory->value);
        $order = PurchaseOrder::query()->findOrFail($this->confirmReceive);
        try {
            $service->receive($order);
        } catch (InvalidArgumentException $e) {
            $this->error = $e->getMessage();
            $this->confirmReceive = null;

            return;
        }
        $this->confirmReceive = null;
        session()->flash('status', 'Purchase '.$order->po_number.' received — stock increased.');
    }

    public function askPay(int $id): void
    {
        $this->authorize(P::ManageInventory->value);
        $this->paying = $id;
        $this->payAmount = '';
        $this->payAccountId = null;
    }

    /** Pay the supplier part of what this purchase still owes. */
    public function recordPayment(PurchaseService $service): void
    {
        $this->authorize(P::ManageInventory->value);
        $order = PurchaseOrder::query()->findOrFail($this->paying);
        $this->validate([
            'payAmount' => ['required', 'regex:/^\d{1,7}(\.\d{1,2})?$/'],
            'payAccountId' => ['nullable', 'integer', 'exists:cash_accounts,id'],
        ]);
        try {
            $service->recordPayment($order, Money::toPoisha($this->payAmount), $this->payAccountId, auth()->id());
        } catch (InvalidArgumentException $e) {
            $this->error = $e->getMessage();
            $this->paying = null;

            return;
        }
        $this->paying = null;
        $this->payAccountId = null;
        session()->flash('status', 'Payment recorded on '.$order->po_number.'.');
    }

    public function askCancel(int $id): void
    {
        $this->authorize(P::ManageInventory->value);
        $this->confirmCancel = $id;
    }

    public function cancelOrder(PurchaseService $service): void
    {
        $this->authorize(P::ManageInventory->value);
        $order = PurchaseOrder::query()->findOrFail($this->confirmCancel);
        try {
            $service->cancel($order);
        } catch (InvalidArgumentException $e) {
            $this->error = $e->getMessage();
            $this->confirmCancel = null;

            return;
        }
        $this->confirmCancel = null;
        session()->flash('status', 'Purchase '.$order->po_number.' cancelled.');
    }

    public function toggle(int $id): void
    {
        $this->expanded = $this->expanded === $id ? null : $id;
    }

    private static function taka(?int $poisha): string
    {
        return rtrim(rtrim(number_format(($poisha ?? 0) / 100, 2, '.', ''), '0'), '.') ?: '0';
    }

    public function render(): View
    {
        $orders = PurchaseOrder::query()
            ->with(['supplier', 'items'])
            ->when(trim($this->search) !== '', function ($q) {
                $like = '%'.addcslashes(trim($this->search), '%_\\').'%';
                $q->where('po_number', 'like', $like);
            })
            ->when($this->supplier !== '', fn ($q) => $q->where('supplier_id', (int) $this->supplier))
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->latest('id')
            ->paginate(15);

        $formTotal = (int) collect($this->formItems)->sum(fn ($row) =>
            (int) $row['quantity'] * (preg_match('/^\d{1,7}(\.\d{1,2})?$/', $row['cost'] ?? '') ? Money::toPoisha($row['cost']) : 0));

        // Product picker for the draft: name or SKU, one row per product.
        $productResults = [];
        $q = trim($this->productQuery);
        if ($this->forming && mb_strlen($q) >= 2) {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $productResults = Product::query()
                ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('sku', 'like', $like))
                ->orderBy('name')->limit(8)->get();
        }

        // Variants + names for the draft rows (so the form can show them).
        $rowProducts = [];
        $rowVariants = [];
        foreach ($this->formItems as $row) {
            $pid = (int) $row['product_id'];
            $rowProducts[$pid] ??= Product::query()->find($pid);
            if ($rowProducts[$pid]?->isVariable()) {
                $rowVariants[$pid] ??= ProductVariant::query()->where('product_id', $pid)
                    ->where('is_active', true)->orderBy('title')->get();
            }
        }

        return view('livewire.admin.purchasing.purchases', [
            'orders' => $orders,
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'allSuppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'cashAccounts' => CashAccount::query()->orderBy('name')->get(['id', 'name']),
            'formTotal' => $formTotal,
            'productResults' => $productResults,
            'rowProducts' => $rowProducts,
            'rowVariants' => $rowVariants,
            'payOrder' => $this->paying ? PurchaseOrder::query()->find($this->paying) : null,
            'receiveOrder' => $this->confirmReceive ? PurchaseOrder::query()->with('items')->find($this->confirmReceive) : null,
        ]);
    }
}

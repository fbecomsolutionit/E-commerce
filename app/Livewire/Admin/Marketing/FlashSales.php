<?php

namespace App\Livewire\Admin\Marketing;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Models\Product;
use App\Domain\Promotions\Models\FlashSale;
use App\Domain\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Flash sales: one product at one flash price for a time window, with an
 * optional stock cap. The cart charges the flash price while the sale is
 * live (see FlashSaleService); when the window ends or the cap is reached,
 * the normal price returns by itself — nothing else to switch off.
 */
#[Layout('layouts::admin')]
#[Title('Flash sales')]
class FlashSales extends Component
{
    use WithPagination;

    #[Locked]
    public ?int $flashSaleId = null;

    public ?int $productId = null;

    public string $flashPrice = '';

    public string $stockCap = '';

    public string $startsAt = '';

    public string $endsAt = '';

    public bool $isActive = true;

    /** The new/edit flash-sale popup is open. Only the view; every action checks the permission itself. */
    public bool $formOpen = false;

    public function mount(): void
    {
        $this->authorize(P::ManageCoupons->value);
    }

    public function create(): void
    {
        $this->authorize(P::ManageCoupons->value);
        $this->resetForm();
        $this->formOpen = true;
    }

    public function edit(int $id): void
    {
        $this->authorize(P::ManageCoupons->value);
        $sale = FlashSale::query()->findOrFail($id);
        $this->resetForm();
        $this->flashSaleId = $sale->id;
        $this->formOpen = true;
        $this->productId = $sale->product_id;
        $this->flashPrice = Money::toInput($sale->flash_price);
        $this->stockCap = $sale->stock_cap !== null ? (string) $sale->stock_cap : '';
        $this->startsAt = $sale->starts_at?->format('Y-m-d\TH:i') ?? '';
        $this->endsAt = $sale->ends_at?->format('Y-m-d\TH:i') ?? '';
        $this->isActive = $sale->is_active;
    }

    public function cancel(): void
    {
        $this->resetForm();
        $this->formOpen = false;
    }

    public function save(AuditLogger $audit): void
    {
        $this->authorize(P::ManageCoupons->value);
        $this->validate([
            'productId' => ['required', 'integer', Rule::exists('products', 'id')],
            'flashPrice' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'stockCap' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'startsAt' => ['nullable', 'date'],
            'endsAt' => ['nullable', 'date', 'after:startsAt'],
            'isActive' => ['boolean'],
        ]);

        $product = Product::query()->findOrFail($this->productId);
        $flashPrice = Money::toPoisha($this->flashPrice);
        if ($flashPrice <= 0 || $flashPrice >= $product->price) {
            $this->addError('flashPrice', 'The flash price must be below the normal price ('.Money::format($product->price).').');

            return;
        }
        if ($this->stockCap !== '' && (int) $this->stockCap <= $this->soldCountOf($this->flashSaleId)) {
            $this->addError('stockCap', 'The cap cannot be below what has already sold at the flash price.');

            return;
        }
        // One live deal per product at a time: overlapping windows would make
        // the cart pick one silently, so the owner chooses instead.
        $overlap = FlashSale::query()->where('product_id', $product->id)->where('is_active', true)
            ->when($this->flashSaleId, fn ($q) => $q->whereKeyNot($this->flashSaleId))
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $this->endsAt ?: now()->addYears(10)))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $this->startsAt ?: now()->subYears(10)))
            ->exists();
        if ($overlap) {
            $this->addError('productId', 'This product already has a flash sale in that period. End or switch off the other one first.');

            return;
        }

        $sale = $this->flashSaleId ? FlashSale::query()->findOrFail($this->flashSaleId) : new FlashSale;
        $sale->fill([
            'product_id' => $product->id,
            'flash_price' => $flashPrice,
            'stock_cap' => $this->stockCap === '' ? null : (int) $this->stockCap,
            'starts_at' => $this->startsAt ?: null,
            'ends_at' => $this->endsAt ?: null,
            'is_active' => $this->isActive,
        ])->save();

        $audit->log($this->flashSaleId ? 'flash_sale.updated' : 'flash_sale.created', $sale, [], ['product' => $product->name, 'flash_price' => $flashPrice]);
        $this->resetForm();
        $this->formOpen = false;
        $this->dispatch('hs-toast', message: 'Flash sale saved.');
    }

    public function toggle(int $id, AuditLogger $audit): void
    {
        $this->authorize(P::ManageCoupons->value);
        $sale = FlashSale::query()->findOrFail($id);
        $sale->update(['is_active' => ! $sale->is_active]);
        $audit->log('flash_sale.toggled', $sale, [], ['is_active' => $sale->is_active]);
    }

    private function soldCountOf(?int $id): int
    {
        return $id ? (int) (FlashSale::query()->find($id)?->sold_count ?? 0) : 0;
    }

    private function resetForm(): void
    {
        $this->reset(['flashSaleId', 'productId', 'flashPrice', 'stockCap', 'startsAt', 'endsAt', 'isActive']);
        $this->resetValidation();
    }

    public function render(): View
    {
        $sales = FlashSale::query()->with('product:id,name,price')->latest('id')->paginate(10);

        return view('livewire.admin.marketing.flash-sales', [
            'sales' => $sales,
            'products' => Product::query()->orderBy('name')->get(['id', 'name', 'price']),
        ]);
    }
}

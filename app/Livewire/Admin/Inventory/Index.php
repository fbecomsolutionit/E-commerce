<?php

namespace App\Livewire\Admin\Inventory;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Models\InventoryMovement;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\InventoryService;
use App\Support\Export\CsvDownload;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Inventory (B3): one page for stock, the stock ledger and stock-takes.
 * Stock itself is never changed here directly — every change goes through
 * InventoryService (row lock, below-zero guard, ledger row), the same
 * single choke-point the rest of the shop uses.
 */
#[Layout('layouts::admin')]
#[Title('Inventory')]
class Index extends Component
{
    use WithPagination;

    public const TABS = ['stock' => 'Stock', 'ledger' => 'Movement history', 'count' => 'Stock take'];

    public const STOCK_FILTERS = ['all' => 'All stock', 'low' => 'Low stock', 'out' => 'Out of stock'];

    /** Stock rows shown on one page (products; each variation is its own row). */
    public const PER_PAGE = 20;

    #[Url(except: 'stock')]
    public string $tab = 'stock';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: 'all')]
    public string $stockFilter = 'all';

    #[Url(except: '')]
    public string $reason = '';

    /** Stock-take: the product being counted (its variations are counted too). */
    #[Locked]
    public ?int $countProductId = null;

    /** Row key ("p:12" or "v:34") => counted quantity typed by staff. */
    public array $counts = [];

    public function mount(): void
    {
        $this->authorize(P::ManageInventory->value);
        if (! array_key_exists($this->tab, self::TABS)) {
            $this->tab = 'stock';
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStockFilter(): void
    {
        $this->resetPage();
    }

    public function updatedReason(): void
    {
        $this->resetPage();
    }

    public function setTab(string $tab): void
    {
        if (array_key_exists($tab, self::TABS)) {
            $this->tab = $tab;
            $this->resetPage();
        }
    }

    // ---- Stock take -------------------------------------------------------

    /** Pick a product to count: its variations (if any) are counted one by one. */
    public function startCount(int $productId): void
    {
        $this->authorize(P::ManageInventory->value);
        $product = Product::query()->with('variants')->findOrFail($productId);
        $this->countProductId = $product->id;
        $this->counts = [];
        foreach ($this->countRows($product) as $row) {
            $this->counts[$row['key']] = (string) $row['stock'];
        }
    }

    public function cancelCount(): void
    {
        $this->countProductId = null;
        $this->counts = [];
    }

    /**
     * Save the counted quantities. Only rows whose count differs are written,
     * each as a "correction" through InventoryService (so the ledger shows
     * "Stock take" with the staff member's name).
     */
    public function saveCount(InventoryService $inventory, AuditLogger $audit): void
    {
        $this->authorize(P::ManageInventory->value);
        $product = Product::query()->with('variants')->findOrFail($this->countProductId ?? 0);
        // Validate every row first, so a bad count cannot leave half the
        // stock-take applied; then one transaction for all the writes (L-20).
        // The per-row difference is computed from the locked row inside
        // set()/adjust().
        $toSet = [];
        foreach ($this->countRows($product) as $row) {
            $counted = (int) ($this->counts[$row['key']] ?? $row['stock']);
            if ($counted < 0) {
                $this->addError('counts.'.$row['key'], 'Counted stock cannot be below zero.');

                return;
            }
            if ($counted !== $row['stock']) {
                $toSet[] = [$row['variant'], $counted];
            }
        }
        $changed = DB::transaction(function () use ($inventory, $product, $toSet) {
            foreach ($toSet as [$variant, $counted]) {
                $inventory->set($product, $variant, $counted, 'correction', 'Stock take');
            }

            return count($toSet);
        });
        $audit->log('inventory.stock-take', $product, [], ['changed_rows' => $changed]);
        $this->cancelCount();
        $this->dispatch('hs-toast', message: $changed > 0
            ? "Stock take saved: {$changed} ".($changed === 1 ? 'row' : 'rows').' updated.'
            : 'Stock take saved: everything already matched.');
    }

    /**
     * Countable rows for a product: one row per variation, or one row for the
     * product itself when it has no variations.
     *
     * @return list<array{key: string, label: string, sku: string|null, stock: int, variant: ProductVariant|null}>
     */
    private function countRows(Product $product): array
    {
        if ($product->isVariable()) {
            return $product->variants->map(fn (ProductVariant $v) => [
                'key' => 'v:'.$v->id, 'label' => $v->title, 'sku' => $v->sku, 'stock' => $v->stock, 'variant' => $v,
            ])->all();
        }

        return [['key' => 'p:'.$product->id, 'label' => $product->name, 'sku' => $product->sku, 'stock' => $product->stock, 'variant' => null]];
    }

    // ---- Export -----------------------------------------------------------

    /** Download the current tab (stock list or movement history) as a CSV file. */
    public function export(string $kind, AuditLogger $audit): StreamedResponse
    {
        $this->authorize(P::ManageInventory->value);
        $this->authorize(P::ExportProducts->value);

        if ($kind === 'ledger') {
            $audit->log('inventory.ledger-exported');
            $query = $this->ledgerQuery()->with(['product:id,name', 'variant:id,title', 'user:id,name']);

            return CsvDownload::make('inventory-movements', ['Date', 'Product', 'Variation', 'Change', 'Balance after', 'Reason', 'By', 'Note'],
                $query, fn (InventoryMovement $m) => [
                    $m->created_at?->format('Y-m-d H:i'), $m->product?->name, $m->variant?->title,
                    $m->change, $m->balance_after, $m->reason, $m->user?->name, $m->note,
                ]);
        }

        $audit->log('inventory.exported', null, [], ['filter' => $this->stockFilter, 'search' => trim($this->search) ?: null]);
        $rows = $this->stockRows($this->stockQuery()->get());

        return CsvDownload::make('inventory', ['Product', 'Variation', 'SKU', 'Stock', 'Low-stock alert at', 'Status'],
            $rows, fn (array $r) => [
                $r['product']->name, $r['variant']?->title, $r['sku'], $r['stock'], $r['threshold'], $r['status'],
            ]);
    }

    // ---- Queries ----------------------------------------------------------

    /** @return \Illuminate\Database\Eloquent\Builder<Product> */
    private function stockQuery()
    {
        $term = trim($this->search);

        return Product::query()->with('variants')
            ->when($term !== '', fn ($q) => $q->where('name', 'like', '%'.$term.'%')
                ->orWhere('sku', 'like', '%'.$term.'%')
                ->orWhereHas('variants', fn ($v) => $v->where('sku', 'like', '%'.$term.'%')->orWhere('title', 'like', '%'.$term.'%')))
            ->orderBy('name');
    }

    /**
     * Flatten products into one row per variation (or one row for a product
     * without variations), with the low/out-of-stock filter applied.
     *
     * @param  Collection<int, Product>  $products
     * @return list<array{product: Product, variant: ProductVariant|null, sku: string|null, stock: int, threshold: int, status: string}>
     */
    private function stockRows(Collection $products): array
    {
        $rows = [];
        foreach ($products as $product) {
            $targets = $product->isVariable() ? $product->variants : collect([null]);
            foreach ($targets as $variant) {
                $stock = $variant ? $variant->stock : $product->stock;
                $status = $this->stockStatus($product, $stock);
                if ($this->stockFilter === 'low' && $status !== 'low') {
                    continue;
                }
                if ($this->stockFilter === 'out' && $status !== 'out') {
                    continue;
                }
                $rows[] = [
                    'product' => $product,
                    'variant' => $variant,
                    'sku' => $variant ? $variant->sku : $product->sku,
                    'stock' => $stock,
                    'threshold' => $product->low_stock_threshold,
                    'status' => $status,
                ];
            }
        }

        return $rows;
    }

    private function stockStatus(Product $product, int $stock): string
    {
        if (! $product->track_stock) {
            return 'not-tracked';
        }
        if ($stock <= 0) {
            return 'out';
        }
        if ($stock <= $product->low_stock_threshold) {
            return 'low';
        }

        return 'ok';
    }

    /** @return \Illuminate\Database\Eloquent\Builder<InventoryMovement> */
    private function ledgerQuery()
    {
        $term = trim($this->search);

        return InventoryMovement::query()->latest('id')
            ->when($this->reason !== '', fn ($q) => $q->where('reason', $this->reason))
            ->when($term !== '', fn ($q) => $q->whereHas('product', fn ($p) => $p->where('name', 'like', '%'.$term.'%'))
                ->orWhereHas('variant', fn ($v) => $v->where('title', 'like', '%'.$term.'%')));
    }

    public function render(): View
    {
        $stock = null;
        $ledger = null;
        $countProduct = null;
        $countRows = [];
        if ($this->tab === 'stock') {
            $stock = $this->stockQuery()->paginate(self::PER_PAGE);
            // Filtering happens on the flattened rows, so the page may hold
            // fewer rows than PER_PAGE when a low/out filter is on.
            $stock->setCollection(collect($this->stockRows($stock->getCollection())));
        } elseif ($this->tab === 'ledger') {
            $ledger = $this->ledgerQuery()->with(['product:id,name', 'variant:id,title', 'user:id,name'])->paginate(30);
        } else {
            $countProduct = $this->countProductId ? Product::query()->with('variants')->find($this->countProductId) : null;
            $countRows = $countProduct ? $this->countRows($countProduct) : [];
        }

        return view('livewire.admin.inventory.index', [
            'stock' => $stock,
            'ledger' => $ledger,
            'countProduct' => $countProduct,
            'countRows' => $countRows,
            'countChoices' => $this->tab === 'count' && ! $countProduct
                ? Product::query()->when(trim($this->search) !== '', fn ($q) => $q->where('name', 'like', '%'.trim($this->search).'%')->orWhere('sku', 'like', '%'.trim($this->search).'%'))
                    ->orderBy('name')->limit(20)->get(['id', 'name', 'type'])
                : collect(),
            'reasons' => InventoryService::REASONS,
            'canExport' => auth()->user()->can(P::ExportProducts->value),
        ]);
    }
}

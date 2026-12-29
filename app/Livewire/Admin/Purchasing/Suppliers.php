<?php

namespace App\Livewire\Admin\Purchasing;

use App\Domain\Access\Permission as P;
use App\Domain\Purchasing\Models\Supplier;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Suppliers: who the shop buys products from. A supplier with purchase
 * orders on file cannot be deleted — the buying record stays. Deactivating
 * (instead of deleting) hides a supplier from new purchase orders.
 */
#[Layout('layouts::admin')]
#[Title('Suppliers')]
class Suppliers extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $active = '';

    public bool $editing = false;

    #[Locked]
    public ?int $supplierId = null;

    public string $name = '';

    public string $contactPerson = '';

    public string $phone = '';

    public string $email = '';

    public string $address = '';

    public string $notes = '';

    public bool $isActive = true;

    #[Locked]
    public ?int $deleting = null;

    public ?string $error = null;

    public function mount(): void
    {
        $this->authorize(P::ManageInventory->value);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'active'], true)) {
            $this->resetPage();
        }
    }

    public function create(): void
    {
        $this->authorize(P::ManageInventory->value);
        $this->reset(['supplierId', 'name', 'contactPerson', 'phone', 'email', 'address', 'notes']);
        $this->isActive = true;
        $this->error = null;
        $this->editing = true;
    }

    public function edit(int $id): void
    {
        $this->authorize(P::ManageInventory->value);
        $supplier = Supplier::query()->findOrFail($id);
        $this->supplierId = $supplier->id;
        $this->name = $supplier->name;
        $this->contactPerson = (string) $supplier->contact_person;
        $this->phone = (string) $supplier->phone;
        $this->email = (string) $supplier->email;
        $this->address = (string) $supplier->address;
        $this->notes = (string) $supplier->notes;
        $this->isActive = $supplier->is_active;
        $this->error = null;
        $this->editing = true;
    }

    public function save(): void
    {
        $this->authorize(P::ManageInventory->value);
        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'contactPerson' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:120'],
            'address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'isActive' => ['boolean'],
        ]);

        $data = [
            'name' => trim($this->name),
            'contact_person' => trim($this->contactPerson) ?: null,
            'phone' => trim($this->phone) ?: null,
            'email' => trim($this->email) ?: null,
            'address' => trim($this->address) ?: null,
            'notes' => trim($this->notes) ?: null,
            'is_active' => $this->isActive,
        ];

        if ($this->supplierId) {
            Supplier::query()->findOrFail($this->supplierId)->forceFill($data)->save();
            $message = 'Supplier updated.';
        } else {
            (new Supplier)->forceFill($data)->save();
            $message = 'Supplier added.';
        }
        $this->editing = false;
        session()->flash('status', $message);
    }

    public function cancel(): void
    {
        $this->editing = false;
        $this->deleting = null;
    }

    public function askDelete(int $id): void
    {
        $this->authorize(P::ManageInventory->value);
        $this->deleting = $id;
    }

    public function delete(): void
    {
        $this->authorize(P::ManageInventory->value);
        $supplier = Supplier::query()->findOrFail($this->deleting);
        if ($supplier->hasPurchases()) {
            $this->error = '“'.$supplier->name.'” has purchase orders on file and cannot be deleted. Deactivate the supplier instead.';
            $this->deleting = null;

            return;
        }
        $supplier->delete();
        $this->deleting = null;
        session()->flash('status', 'Supplier deleted.');
    }

    public function render(): View
    {
        $suppliers = Supplier::query()
            ->when(trim($this->search) !== '', function ($q) {
                $like = '%'.addcslashes(trim($this->search), '%_\\').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)
                    ->orWhere('contact_person', 'like', $like)->orWhere('phone', 'like', $like));
            })
            ->when($this->active === '1', fn ($q) => $q->where('is_active', true))
            ->when($this->active === '0', fn ($q) => $q->where('is_active', false))
            ->withCount('purchaseOrders')
            ->orderBy('name')
            ->paginate(15);

        return view('livewire.admin.purchasing.suppliers', ['suppliers' => $suppliers]);
    }
}

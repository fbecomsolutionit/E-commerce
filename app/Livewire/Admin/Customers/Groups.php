<?php

namespace App\Livewire\Admin\Customers;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Customers\CustomerGroupMatcher;
use App\Domain\Customers\Models\CustomerGroup;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Customer groups (Phase B1): owner-defined groups with an optional auto-rule
 * (e.g. 2+ delivered orders → VIP). Manual assignment happens on the customer
 * page and here; the auto-rule only adds, never removes.
 */
#[Layout('layouts::admin')]
#[Title('Customer groups')]
class Groups extends Component
{
    public bool $editing = false;

    #[Locked]
    public ?int $groupId = null;

    public string $name = '';

    public string $color = '#065F46';

    public string $description = '';

    public string $ruleType = '';

    public string $ruleValue = '';

    public bool $isActive = true;

    #[Locked]
    public ?int $deleting = null;

    public function mount(): void
    {
        $this->authorize(P::ManageCustomers->value);
    }

    public function create(): void
    {
        $this->authorize(P::ManageCustomers->value);
        $this->cancel();
        $this->editing = true;
    }

    public function edit(int $id): void
    {
        $this->authorize(P::ManageCustomers->value);
        $group = CustomerGroup::query()->findOrFail($id);
        $this->resetErrorBag();
        $this->groupId = $group->id;
        $this->name = $group->name;
        $this->color = $group->color;
        $this->description = (string) $group->description;
        $this->ruleType = (string) ($group->rule_type ?? '');
        $this->ruleValue = $group->rule_value === null ? '' : (string) $group->rule_value;
        $this->isActive = $group->is_active;
        $this->editing = true;
    }

    public function cancel(): void
    {
        $this->reset('editing', 'groupId', 'name', 'color', 'description', 'ruleType', 'ruleValue', 'isActive', 'deleting');
        $this->isActive = true;
        $this->color = '#065F46';
        $this->resetErrorBag();
    }

    public function save(AuditLogger $audit): void
    {
        $this->authorize(P::ManageCustomers->value);
        $this->validate([
            'name' => ['required', 'string', 'max:80'],
            'color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'description' => ['nullable', 'string', 'max:255'],
            'ruleType' => ['nullable', 'string', Rule::in(array_keys(CustomerGroup::RULES))],
            'ruleValue' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'isActive' => ['boolean'],
        ], [], ['ruleType' => 'auto-rule', 'ruleValue' => 'rule value']);

        $needsValue = in_array($this->ruleType, ['delivered_min', 'spent_min'], true);
        if ($needsValue && $this->ruleValue === '') {
            $this->addError('ruleValue', 'Enter a number for this rule.');

            return;
        }

        $group = $this->groupId ? CustomerGroup::query()->findOrFail($this->groupId) : new CustomerGroup;
        $old = $group->exists ? $group->only(['name', 'rule_type']) : [];
        $group->forceFill([
            'name' => trim($this->name),
            'color' => $this->color,
            'description' => trim($this->description) ?: null,
            'rule_type' => $this->ruleType === '' ? null : $this->ruleType,
            'rule_value' => $needsValue ? (int) $this->ruleValue : null,
            'is_active' => $this->isActive,
            'created_by' => $group->created_by ?? auth()->id(),
        ])->save();
        $audit->log($this->groupId ? 'customer_group.updated' : 'customer_group.created', $group, $old, $group->only(['name', 'rule_type']));
        $this->cancel();
        $this->dispatch('hs-toast', message: 'Group saved.');
    }

    /** Run the auto-rule now: add every matching customer who is not yet a member. */
    public function refreshMembers(int $id, CustomerGroupMatcher $matcher, AuditLogger $audit): void
    {
        $this->authorize(P::ManageCustomers->value);
        $group = CustomerGroup::query()->findOrFail($id);
        $added = $matcher->refresh($group);
        $audit->log('customer_group.refreshed', $group, [], ['added' => $added]);
        $this->dispatch('hs-toast', message: $added > 0 ? $added.' customer(s) added to '.$group->name.'.' : 'No new customers match this rule.');
    }

    public function askDelete(int $id): void
    {
        $this->authorize(P::ManageCustomers->value);
        $this->deleting = CustomerGroup::query()->findOrFail($id)->id;
    }

    public function delete(AuditLogger $audit): void
    {
        $this->authorize(P::ManageCustomers->value);
        $group = CustomerGroup::query()->findOrFail($this->deleting);
        $audit->log('customer_group.deleted', $group, $group->only(['name']));
        $group->delete(); // members pivot rows go with it; past campaigns keep their group_name snapshot
        $this->cancel();
        $this->dispatch('hs-toast', message: 'Group deleted.');
    }

    public function render(): View
    {
        return view('livewire.admin.customers.groups', [
            'groups' => CustomerGroup::query()->withCount('members')->orderBy('name')->get(),
            'rules' => CustomerGroup::RULES,
            'colors' => CustomerGroup::COLORS,
            'asked' => $this->deleting ? CustomerGroup::query()->withCount('members')->find($this->deleting) : null,
        ]);
    }
}

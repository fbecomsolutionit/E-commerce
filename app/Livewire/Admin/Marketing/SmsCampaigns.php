<?php

namespace App\Livewire\Admin\Marketing;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Customers\Models\CustomerGroup;
use App\Domain\Messaging\SmsCampaignService;
use App\Domain\Messaging\Models\SmsCampaign;
use App\Domain\Messaging\StaffSms;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Promo SMS campaigns (feature 30): pick a customer group, write one message,
 * send now or schedule it. Sending runs in cap-aware batches (see
 * SendSmsCampaign) — the caps are never raised for campaigns.
 */
#[Layout('layouts::admin')]
#[Title('SMS campaigns')]
class SmsCampaigns extends Component
{
    use WithPagination;

    public bool $creating = false;

    public string $name = '';

    public string $groupId = '';

    public string $body = '';

    public string $sendAt = '';

    public bool $schedule = false;

    #[Locked]
    public ?int $viewing = null;

    public function mount(): void
    {
        $this->authorize(P::ManageSms->value);
    }

    public function create(): void
    {
        $this->authorize(P::ManageSms->value);
        $this->reset('name', 'groupId', 'body', 'sendAt', 'schedule', 'viewing');
        $this->creating = true;
    }

    public function cancel(): void
    {
        $this->authorize(P::ManageSms->value);
        $this->reset('creating', 'name', 'groupId', 'body', 'sendAt', 'schedule', 'viewing');
        $this->resetErrorBag();
    }

    public function save(SmsCampaignService $campaigns, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSms->value);
        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'groupId' => ['required', 'integer', 'exists:customer_groups,id'],
            'body' => ['required', 'string', 'max:'.StaffSms::MAX_LENGTH],
            'sendAt' => ['nullable', 'date_format:Y-m-d\TH:i', 'after:now'],
        ], ['body.max' => 'Keep the message under '.StaffSms::MAX_LENGTH.' characters.'], ['groupId' => 'group', 'sendAt' => 'send time']);

        $group = CustomerGroup::query()->findOrFail((int) $this->groupId);
        $members = $group->members()->whereNotNull('phone')->where('is_blocked', false)->count();
        if ($members === 0) {
            $this->addError('groupId', 'This group has no customers with a mobile number yet.');

            return;
        }

        $campaign = $campaigns->create(auth()->user(), $group, $this->name, $this->body, $this->schedule ? $this->sendAt : null);
        // The service also logs the bare event; this entry carries the detail the
        // audit needs (id, name, recipients). There is no per-SMS price in the
        // codebase, so no cost can be recorded here.
        $audit->log('sms_campaign.created', $campaign, [], ['name' => $campaign->name, 'group' => $group->name, 'recipients' => $members, 'scheduled_at' => $this->schedule ? $this->sendAt : null]);
        if ($this->schedule) {
            $campaigns->schedule($campaign, $this->sendAt);
            $this->dispatch('hs-toast', message: 'Campaign scheduled for '.now()->parse($this->sendAt)->format('j M, h:i A').'.');
        } else {
            $campaigns->sendNow($campaign);
            $campaign = $campaign->fresh() ?? $campaign;
            $audit->log('sms_campaign.sent', $campaign, [], ['name' => $campaign->name, 'group' => $group->name, 'recipients' => (int) $campaign->total_recipients]);
            $this->dispatch('hs-toast', message: 'Campaign started — sending in batches.');
        }
        $this->cancel();
    }

    public function view(int $id): void
    {
        $this->authorize(P::ManageSms->value);
        $this->viewing = SmsCampaign::query()->findOrFail($id)->id;
    }

    public function cancelCampaign(int $id, SmsCampaignService $campaigns, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSms->value);
        $campaign = SmsCampaign::query()->findOrFail($id);
        $campaigns->cancel($campaign);
        $campaign = $campaign->fresh() ?? $campaign;
        $audit->log('sms_campaign.cancelled', $campaign, [], ['name' => $campaign->name, 'sent' => (int) $campaign->sent_count, 'recipients' => (int) $campaign->total_recipients]);
        $this->dispatch('hs-toast', message: 'Campaign cancelled. Messages already sent stay sent.');
    }

    public function render(): View
    {
        return view('livewire.admin.marketing.sms-campaigns', [
            'campaigns' => SmsCampaign::query()->latest('id')->paginate(10),
            'groups' => CustomerGroup::query()->where('is_active', true)->withCount('members')->orderBy('name')->get(),
            'viewed' => $this->viewing ? SmsCampaign::query()->with(['recipients' => fn ($q) => $q->latest('id')->limit(100)])->find($this->viewing) : null,
            'maxLength' => StaffSms::MAX_LENGTH,
        ]);
    }
}

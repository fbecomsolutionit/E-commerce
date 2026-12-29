<?php

namespace App\Console\Commands;

use App\Domain\Payments\Gateways\Confirmation;
use App\Domain\Payments\Models\Refund;
use App\Domain\Payments\PaymentManager;
use App\Domain\Payments\PaymentService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Reconcile refunds stuck in 'processing' (H-5).
 *
 * Since the H-5 fix, a refund that is still 'processing' at the gateway does
 * NOT reduce the order's paid_amount — the money has not demonstrably left.
 * This command asks the gateway about each processing refund and finalises
 * it only when the gateway confirms the money went out.
 *
 * What the gateway can actually tell us today: no gateway in this codebase
 * exposes a refund-status query — the only evidence is the payment query
 * (PaymentGateway::query()). bKash's query reports the payment's
 * transactionStatus, so a bKash payment that now reads 'Refunded' is
 * finalised automatically. For every other gateway the payment query still
 * reports the payment as paid, which proves nothing about the refund, so
 * those refunds are left 'processing' and reported for a manual check.
 *
 * Manual escape hatch (staff have checked the gateway portal):
 *   php artisan fbecomsolutionit:reconcile-refunds --refund=12 --mark-refunded
 *   php artisan fbecomsolutionit:reconcile-refunds --refund=12 --mark-failed
 * --mark-refunded deducts paid_amount via PaymentService::finaliseRefund();
 * --mark-failed only flips the refund row (paid_amount was never touched).
 * Both are audit-logged by PaymentService.
 */
#[Signature('fbecomsolutionit:reconcile-refunds {--refund= : One refund id to mark by hand} {--mark-refunded : Mark that refund refunded (deducts paid_amount)} {--mark-failed : Mark that refund failed (paid_amount untouched)}')]
#[Description('Finalise refunds stuck in processing once the gateway confirms them.')]
class ReconcileRefunds extends Command
{
    public function handle(PaymentService $payments, PaymentManager $gateways): int
    {
        $refundId = (int) ($this->option('refund') ?? 0);
        if ($refundId > 0) {
            return $this->handleOne($payments, $refundId);
        }

        $finalised = 0;
        $stillProcessing = 0;
        $failed = 0;
        Refund::query()->where('status', 'processing')->with('payment')
            ->orderBy('id')->limit(50)->get()
            ->each(function (Refund $refund) use ($payments, $gateways, &$finalised, &$stillProcessing, &$failed) {
                try {
                    $outcome = $this->check($payments, $gateways, $refund);
                    match ($outcome) {
                        'finalised' => $finalised++,
                        'still-processing' => $stillProcessing++,
                        default => $failed++,
                    };
                } catch (Throwable $e) {
                    $failed++;
                    $this->components->warn('Refund '.$refund->refund_ref.': '.$e->getMessage());
                }
            });

        $this->components->info("Finalised {$finalised}, still processing {$stillProcessing}, failed {$failed} refund(s).");
        if ($stillProcessing > 0) {
            $this->components->info('Refunds left processing need a check in the gateway portal, then --mark-refunded / --mark-failed per refund.');
        }

        return self::SUCCESS;
    }

    /**
     * One refund: ask the gateway, finalise only on positive evidence.
     *
     * @return 'finalised'|'still-processing'|'failed'
     */
    private function check(PaymentService $payments, PaymentManager $gateways, Refund $refund): string
    {
        $payment = $refund->payment;
        if (! $payment) {
            $this->components->warn('Refund '.$refund->refund_ref.' has no payment; leaving it processing.');

            return 'still-processing';
        }

        $driver = $gateways->driver($payment->gateway);
        $result = $driver->query($payment);

        // bKash reports the payment's transactionStatus in the query raw
        // payload: 'Refunded' means the money went out.
        $txnStatus = strtolower((string) ($result->raw['transactionstatus'] ?? ''));
        if (in_array($txnStatus, ['refunded', 'partially refunded'], true)) {
            $payments->finaliseRefund($refund->refresh());
            $this->components->info('Refund '.$refund->refund_ref.' confirmed refunded by '.$payment->gateway.'; paid_amount reduced.');

            return 'finalised';
        }

        if ($result->status === Confirmation::PAID && $result->amount !== null && $result->amount >= $payment->amount) {
            // The gateway still shows the full payment as paid: the refund
            // has not landed (or this gateway's query cannot see refunds).
            $this->components->warn('Refund '.$refund->refund_ref.' ('.$payment->gateway.'): gateway still shows the payment as paid; leaving it processing.');

            return 'still-processing';
        }

        if ($result->status === Confirmation::UNKNOWN) {
            $this->components->warn('Refund '.$refund->refund_ref.' ('.$payment->gateway.'): gateway could not be reached ('.$result->message.'); leaving it processing.');

            return 'still-processing';
        }

        // Any other answer (failed/cancelled/pending) is not proof the refund
        // happened — leave it for a human to check, do not guess.
        $this->components->warn('Refund '.$refund->refund_ref.' ('.$payment->gateway.'): gateway query returned '.$result->status.'; leaving it processing.');

        return 'still-processing';
    }

    private function handleOne(PaymentService $payments, int $refundId): int
    {
        $refund = Refund::query()->findOrFail($refundId);
        if ($refund->status !== 'processing') {
            $this->components->error('Refund '.$refund->refund_ref.' is '.$refund->status.', not processing.');

            return self::FAILURE;
        }
        if ($this->option('mark-refunded')) {
            $payments->finaliseRefund($refund);
            $this->components->info('Refund '.$refund->refund_ref.' marked refunded; paid_amount reduced.');

            return self::SUCCESS;
        }
        if ($this->option('mark-failed')) {
            $payments->failRefund($refund, null, 'Marked failed from the reconcile command after a gateway-portal check.');
            $this->components->info('Refund '.$refund->refund_ref.' marked failed; paid_amount untouched.');

            return self::SUCCESS;
        }
        $this->components->error('Give --mark-refunded or --mark-failed for a single refund.');

        return self::FAILURE;
    }
}

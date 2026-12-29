<?php

namespace App\Domain\Payments\Gateways;

use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Models\Payment;
use Illuminate\Http\Request;

/**
 * DBBL Rocket merchant payments (docs/research/payments.md §8).
 *
 * INTEGRATION POINTS — deliberately unimplemented: Dutch-Bangla Bank
 * publishes NO public Rocket merchant API. There is no public sandbox, no
 * public endpoint list and no public checkout spec; the Biller credentials
 * (Biller ID, Terminal ID, password) come from the DBBL merchant portal and
 * the API details come from DBBL on onboarding. Until the owner brings those
 * docs, this driver refuses every payment (isConfigured() is false, so the
 * checkout never offers Rocket) instead of guessing at endpoints.
 *
 * When the docs arrive, fill in, in this order:
 *   1. initiate(): POST the create-payment endpoint with the attempt id and
 *      amount; return the hosted payment URL + the gateway's payment id.
 *   2. query(): GET/POST the transaction-status endpoint with OUR attempt id
 *      (never a browser-posted one) and map it to a Confirmation.
 *   3. confirm(): call query() — the browser return is only a lookup hint.
 *   4. ipnReference(): pull the attempt id out of DBBL's callback/IPN.
 *   5. refund(): only if DBBL documents one; otherwise keep it throwing
 *      and refund from the DBBL portal (recorded here as manual).
 * Then flip isConfigured() to require the real credentials.
 */
class RocketGateway implements PaymentGateway
{
    /** @param array{base_url?: ?string, biller_id?: ?string, terminal_id?: ?string, password?: ?string} $config */
    public function __construct(private readonly array $config) {}

    public function key(): string
    {
        return 'rocket';
    }

    public function label(): string
    {
        return 'Rocket';
    }

    public function isConfigured(): bool
    {
        // False on purpose: the merchant API itself is not wired yet (see the
        // class docblock). Credentials alone must not switch Rocket on.
        return false;
    }

    public function isRedirect(): bool
    {
        return true;
    }

    public function supportsRefund(): bool
    {
        return false;
    }

    public function initiate(Payment $payment, Order $order, string $returnUrl): Initiation
    {
        throw new PaymentException('Rocket online payment is not connected yet. Dutch-Bangla Bank does not publish a public merchant API — ask DBBL for the merchant integration details (Biller ID, Terminal ID and the API spec), then this gateway can be wired up.');
    }

    public function confirm(Payment $payment, Request $request): Confirmation
    {
        return Confirmation::unknown('Rocket online payment is not connected yet.');
    }

    public function query(Payment $payment): Confirmation
    {
        return Confirmation::unknown('Rocket online payment is not connected yet.');
    }

    public function ipnReference(Request $request): ?array
    {
        return null;
    }

    public function refund(Payment $payment, int $amount, string $refundRef, string $reason): RefundResult
    {
        throw new PaymentException('Rocket has no refund API wired up. Refund from the DBBL merchant portal, then record it here as a manual refund.');
    }
}

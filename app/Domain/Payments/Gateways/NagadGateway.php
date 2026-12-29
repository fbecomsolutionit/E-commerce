<?php

namespace App\Domain\Payments\Gateways;

use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Models\Payment;
use App\Domain\Support\Money;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Nagad PGW checkout (docs/research/payments.md §7).
 *
 * Flow (Nagad Online Payment API Integration Guide v3.3, as corroborated by
 * the public SDKs/guides linked in §7 — the guide itself is handed to
 * merchants on onboarding, there is no public online reference):
 *   Initialize → Complete → customer pays on Nagad's page → callback → Verify.
 * Every request carries X-KM-Api-Version: v-0.2.0, X-KM-IP-V4 and
 * X-KM-Client-Type. Sensitive fields are encrypted with Nagad's public key
 * (RSA PKCS#1 v1.5) and the plaintext is signed with the merchant's private
 * key (SHA256withRSA); responses are verified and decrypted the other way.
 *
 * Nagad's v3.3 guide documents NO refund API and NO IPN/webhook, so
 * supportsRefund() is false (refunds go through the merchant portal and are
 * recorded here as manual) and ipnReference() returns null.
 * The base URL is configurable: Nagad issues the live host with live
 * credentials, and sandbox hosts differ between onboarding emails.
 */
class NagadGateway implements PaymentGateway
{
    /** Sandbox host used by the public Nagad SDKs. Nagad emails sometimes list a different sandbox host — paste the one from your onboarding email. */
    public const SANDBOX = 'https://sandbox-ssl.mynagad.com:10061/remote-payment-gateway-1.0/api/dfs';

    /** @param array{base_url?: ?string, merchant_id?: ?string, merchant_private_key?: ?string, nagad_public_key?: ?string, server_ip?: ?string} $config */
    public function __construct(private readonly array $config) {}

    public function key(): string
    {
        return 'nagad';
    }

    public function label(): string
    {
        return 'Nagad';
    }

    public function isConfigured(): bool
    {
        foreach (['base_url', 'merchant_id', 'merchant_private_key', 'nagad_public_key'] as $k) {
            if (blank($this->config[$k] ?? null)) {
                return false;
            }
        }

        return str_starts_with((string) $this->config['base_url'], 'https://');
    }

    public function isSandbox(): bool
    {
        return str_contains((string) ($this->config['base_url'] ?? ''), 'sandbox');
    }

    public function isRedirect(): bool
    {
        return true;
    }

    public function supportsRefund(): bool
    {
        return false;
    }

    /**
     * Check the saved keys load as RSA keys (no network call — Nagad has no
     * lightweight auth endpoint to probe).
     *
     * @throws PaymentException
     */
    public function testConnection(): void
    {
        if (! $this->isConfigured()) {
            throw new PaymentException('Nagad is not set up.');
        }
        if (! $this->privateKey() || ! $this->publicKey()) {
            throw new PaymentException('A Nagad key does not load. Paste the full PEM text (-----BEGIN ... KEY-----) from the Nagad merchant portal.');
        }
    }

    private function base(): string
    {
        return rtrim((string) $this->config['base_url'], '/');
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        return [
            'X-KM-Api-Version' => 'v-0.2.0',
            'X-KM-IP-V4' => (string) ($this->config['server_ip'] ?: request()->server('SERVER_ADDR', '127.0.0.1')),
            'X-KM-Client-Type' => 'PC_WEB',
        ];
    }

    public function initiate(Payment $payment, Order $order, string $returnUrl): Initiation
    {
        if (! $this->isConfigured()) {
            throw new PaymentException('Nagad is not set up.');
        }
        // Nagad order IDs are 5–20 letters or digits; our attempt id fits
        // (HS + order id + T + 10 chars) for any realistic order id.
        $orderId = $payment->attempt_id;
        if (! preg_match('/^[A-Za-z0-9]{5,20}$/', $orderId)) {
            throw new PaymentException('Nagad cannot use this order reference.');
        }

        $merchantId = (string) $this->config['merchant_id'];
        $dateTime = now()->format('YmdHis');
        $challenge = Str::random(20);

        // 1. Initialize — a signed, encrypted handshake returning challenge material.
        $sensitive = json_encode([
            'merchantId' => $merchantId,
            'datetime' => $dateTime,
            'orderId' => $orderId,
            'challenge' => $challenge,
        ]);
        try {
            $response = Http::acceptJson()->asJson()->timeout(30)->withHeaders($this->headers())
                ->post($this->base().'/check-out/initialize/'.$merchantId.'/'.$orderId, [
                    'dateTime' => $dateTime,
                    'sensitiveData' => $this->encrypt($sensitive),
                    'signature' => $this->sign($sensitive),
                ]);
        } catch (ConnectionException) {
            throw new PaymentException('Nagad is not reachable right now. Please try again.');
        }
        $init = $this->decryptResponse((array) $response->json(), 'Nagad could not start the payment');
        $paymentRefId = $init['paymentReferenceId'] ?? null;
        $returnedChallenge = $init['challenge'] ?? null;
        if (! $response->successful() || ! is_string($paymentRefId) || $paymentRefId === '' || ! is_string($returnedChallenge)) {
            throw new PaymentException('Nagad could not start the payment: '.($init['message'] ?? 'unknown error'));
        }

        // 2. Complete — send the order details against that reference.
        $orderSensitive = json_encode([
            'merchantId' => $merchantId,
            'orderId' => $orderId,
            'currencyCode' => '050', // BDT
            'amount' => Money::toDecimal($payment->amount),
            'challenge' => $returnedChallenge,
        ]);
        try {
            $response = Http::acceptJson()->asJson()->timeout(30)->withHeaders($this->headers())
                ->post($this->base().'/check-out/complete/'.$paymentRefId, [
                    'sensitiveData' => $this->encrypt($orderSensitive),
                    'signature' => $this->sign($orderSensitive),
                    'merchantCallbackURL' => $returnUrl,
                ]);
        } catch (ConnectionException) {
            throw new PaymentException('Nagad is not reachable right now. Please try again.');
        }
        $data = (array) $response->json();
        $url = $data['callBackUrl'] ?? null;
        if (! $response->successful() || ($data['status'] ?? null) !== 'Success' || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new PaymentException('Nagad could not start the payment: '.($data['message'] ?? 'unknown error'));
        }

        return new Initiation($url, $paymentRefId, ['paymentReferenceId' => $paymentRefId, 'orderId' => $orderId]);
    }

    public function confirm(Payment $payment, Request $request): Confirmation
    {
        // The callback is only a hint: ?order_id=…&payment_ref_id=…&status=…
        // The verify call below is the proof. Query by OUR stored reference
        // when the browser gives us nothing usable.
        $ref = $request->input('payment_ref_id');
        if (! is_string($ref) || $ref === '') {
            $ref = $payment->gateway_payment_id;
        }

        return $this->verify($ref);
    }

    public function query(Payment $payment): Confirmation
    {
        return $this->verify($payment->gateway_payment_id);
    }

    private function verify(?string $paymentRefId): Confirmation
    {
        if (! $paymentRefId) {
            return new Confirmation(Confirmation::FAILED, message: 'No Nagad payment was created.');
        }
        try {
            $response = Http::acceptJson()->timeout(30)->withHeaders($this->headers())
                ->get($this->base().'/verify/payment/'.$paymentRefId);
        } catch (ConnectionException) {
            return Confirmation::unknown('Nagad not reachable');
        }
        $data = (array) $response->json();
        if (isset($data['sensitiveData'])) {
            try {
                $data = $this->decryptResponse($data, 'Nagad verification could not be read');
            } catch (PaymentException $e) {
                return Confirmation::unknown($e->getMessage());
            }
        }
        $raw = array_intersect_key($data, array_flip(['status', 'statusCode', 'orderId', 'amount', 'merchantId', 'paymentRefId', 'issuerPaymentRefNo', 'issuerPaymentDateTime']));

        return match ((string) ($data['status'] ?? '')) {
            'Success' => new Confirmation(
                Confirmation::PAID,
                amount: Money::fromGateway($data['amount'] ?? null),
                currency: 'BDT',
                merchantTranId: isset($data['orderId']) ? (string) $data['orderId'] : null,
                trxId: isset($data['issuerPaymentRefNo']) ? (string) $data['issuerPaymentRefNo'] : null,
                raw: $raw,
            ),
            'Failed', 'Aborted', 'Cancelled' => new Confirmation(Confirmation::FAILED, raw: $raw, message: 'Nagad says '.(string) ($data['status'] ?? 'failed')),
            default => Confirmation::unknown('Nagad status "'.(string) ($data['status'] ?? 'missing').'"', $raw),
        };
    }

    public function ipnReference(Request $request): ?array
    {
        // Nagad has no IPN/webhook: the browser callback is the only return.
        return null;
    }

    public function refund(Payment $payment, int $amount, string $refundRef, string $reason): RefundResult
    {
        throw new PaymentException('Nagad has no refund API. Refund from the Nagad merchant portal, then record it here as a manual refund.');
    }

    // ---- RSA helpers (Nagad public key encrypts, merchant private key signs/decrypts) ----

    /** @throws PaymentException */
    private function encrypt(string $plain): string
    {
        $key = $this->publicKey();
        if (! $key || ! openssl_public_encrypt($plain, $encrypted, $key, OPENSSL_PKCS1_PADDING)) {
            throw new PaymentException('Nagad public key could not encrypt the payment.');
        }

        return base64_encode($encrypted);
    }

    /** @throws PaymentException */
    private function sign(string $plain): string
    {
        $key = $this->privateKey();
        if (! $key || ! openssl_sign($plain, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new PaymentException('Nagad private key could not sign the payment.');
        }

        return base64_encode($signature);
    }

    /** @throws PaymentException */
    private function decrypt(string $cipher): string
    {
        $key = $this->privateKey();
        if (! $key || ! openssl_private_decrypt(base64_decode($cipher, true) ?: '', $plain, $key, OPENSSL_PKCS1_PADDING)) {
            throw new PaymentException('Nagad answer could not be decrypted. Check the private key in Settings → Payments.');
        }

        return $plain;
    }

    /**
     * Decrypt (and, when Nagad signs it, verify) an encrypted response body.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws PaymentException
     */
    private function decryptResponse(array $data, string $error): array
    {
        $cipher = $data['sensitiveData'] ?? null;
        if (! is_string($cipher) || $cipher === '') {
            return $data;
        }
        $signature = $data['signature'] ?? null;
        if (is_string($signature) && $signature !== '') {
            $key = $this->publicKey();
            if (! $key || openssl_verify($cipher, base64_decode($signature, true) ?: '', $key, OPENSSL_ALGO_SHA256) !== 1) {
                throw new PaymentException('Nagad answer failed its signature check.');
            }
        }
        $decoded = json_decode($this->decrypt($cipher), true);

        return is_array($decoded) ? $decoded : throw new PaymentException($error);
    }

    /** @return resource|null */
    private function privateKey()
    {
        return $this->loadKey((string) ($this->config['merchant_private_key'] ?? ''), true);
    }

    /** @return resource|null */
    private function publicKey()
    {
        return $this->loadKey((string) ($this->config['nagad_public_key'] ?? ''), false);
    }

    /**
     * Accept a PEM key, or a base64 copy of one (as some panels export it).
     * A bare base64 DER private key is re-wrapped as PKCS#8 PEM.
     *
     * @return resource|null
     */
    private function loadKey(string $stored, bool $private)
    {
        $stored = trim($stored);
        if ($stored === '') {
            return null;
        }
        if (str_contains($stored, 'BEGIN')) {
            $pem = $stored;
        } else {
            $decoded = base64_decode($stored, true);
            if ($decoded === false) {
                return null;
            }
            $pem = str_contains($decoded, 'BEGIN') ? $decoded
                : '-----BEGIN '.($private ? 'PRIVATE' : 'PUBLIC').' KEY-----'."\n".chunk_split(base64_encode($decoded), 64, "\n").'-----END '.($private ? 'PRIVATE' : 'PUBLIC').' KEY-----';
        }

        $key = $private ? openssl_pkey_get_private($pem) : openssl_pkey_get_public($pem);

        return $key ?: null;
    }
}

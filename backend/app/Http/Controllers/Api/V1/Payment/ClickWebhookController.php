<?php

namespace App\Http\Controllers\Api\V1\Payment;

use App\Http\Controllers\Controller;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payment\OrderMerchantAccount;
use App\Services\Payment\StoreRefundReview;
use App\Models\StoreTopupRequest;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\PaymentPaid;
use App\Jobs\SubmitClickFiscalData;
use App\Services\Finance\LedgerService;
use App\Services\Payment\Fiscal\OnlineFiscalReceiptBuilder;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

#[Group('Webhooks', "Tashqi xizmatlar chaqiradigan server-to-server endpointlar (Click, Payme, Telegram). Ilovalar ularni chaqirmaydi; javob formati provayderning protokoli.")]
class ClickWebhookController extends Controller
{
    /**
     * Click: Prepare / Complete callback
     *
     * Click SHOP API (form fields `click_trans_id`, `merchant_trans_id`, `amount`, `action`, `sign_string`...);
     * the signature is checked against the provider's secret key. Answers in Click's format (`error`, `error_note`).
     */
    public function handle(Request $request): JsonResponse
    {
        $clickTransId = (string) $request->input('click_trans_id');
        $merchantTransId = (string) $request->input('merchant_trans_id'); // Order UUID
        $amount = (string) $request->input('amount'); // raw string for perfect precision matching
        $action = (string) $request->input('action');
        $error = (int) $request->input('error');

        // SHOP API errors: -8 "Error in request from click" when a required parameter is absent (Complete also needs
        // merchant_prepare_id). An empty value is still checked as usual (an empty sign_string is a -1).
        $required = ['click_trans_id', 'service_id', 'merchant_trans_id', 'amount', 'action', 'sign_time', 'sign_string'];
        if ($action === '1') {
            $required[] = 'merchant_prepare_id';
        }
        if (!$request->exists($required)) {
            return response()->json([
                'error' => -8,
                'error_note' => 'Error in request from click'
            ]);
        }

        // P6-41: a QR shown at a POS till (`pos_qr_<uuid>`) confirms a bill, never an order: the store's own key, no
        // Click fiscal submission (Rizqim issues the receipt)
        if (\App\Models\PosQrPayment::isAccount($merchantTransId)) {
            return app(\App\Domain\Pos\QrPayments\Webhooks\ClickPosQrWebhook::class)->handle($request);
        }

        // 1. Find Order or Topup Request
        $isTopup = str_starts_with($merchantTransId, 'topup_');
        $topupRequest = null;
        $order = null;

        if ($isTopup) {
            $topupUuid = substr($merchantTransId, 6);
            $topupRequest = Str::isUuid($topupUuid) ? StoreTopupRequest::where('uuid', $topupUuid)->first() : null;
            if (!$topupRequest) {
                return response()->json([
                    'error' => -5,
                    'error_note' => 'Topup request not found'
                ]);
            }
        } else {
            $order = $this->findOrder($merchantTransId);

            if (!$order) {
                return response()->json([
                    'error' => -5,
                    'error_note' => 'User/Order not found'
                ]);
            }
        }

        // 2. Validate Signature
        $secretKey = $this->secretKey($order);
        if ($secretKey === null) {
            Log::error('Click webhook rejected: no merchant secret key is configured for this payment (CLICK_SECRET_KEY or the store\'s own key).');
            return response()->json([
                'error' => -1,
                'error_note' => 'Signature verification failed'
            ]);
        }

        // Click SHOP-API: md5(click_trans_id + service_id + SECRET_KEY + merchant_trans_id [+ merchant_prepare_id] + amount + action + sign_time)
        $expectedSign = md5(
            $clickTransId .
            $request->input('service_id') .
            $secretKey .
            $merchantTransId .
            ($action === '1' ? $request->input('merchant_prepare_id') : '') .
            $amount .
            $action .
            $request->input('sign_time')
        );

        if (!hash_equals($expectedSign, (string) $request->input('sign_string'))) {
            return response()->json([
                'error' => -1,
                'error_note' => 'Signature verification failed'
            ]);
        }

        // Audit S7: logged only once the signature holds (the URL is public: an unsigned request wrote whatever it
        // posted into the log), and the payment's identifiers only, never the whole body
        Log::info('Click Webhook Received', [
            'click_trans_id' => $clickTransId,
            'merchant_trans_id' => $merchantTransId,
            'amount' => $amount,
            'action' => $action,
            'error' => $error,
        ]);

        // 3. Verify Error Status
        if ($error < 0) {
            return response()->json([
                'error' => -9,
                'error_note' => 'Transaction error'
            ]);
        }

        // An order placed for another payment method (e.g. cash) is not a Click payer account
        if (!$isTopup && $order->payment_method !== 'click') {
            return response()->json([
                'error' => -5,
                'error_note' => 'Order is not payable via Click'
            ]);
        }

        // 4. Verify Billing Amount matches exactly: so'm with at most whole tiyin ("50000", "50000.00"); a sub-tiyin
        // digit ("50000.001") is refused, never rounded into a match
        $expectedAmount = $isTopup ? $topupRequest->amount : $order->total_price;
        if (!is_numeric($amount) || $this->hasSubTiyin($amount) || !Money::of($amount)->equals($expectedAmount)) {
            return response()->json([
                'error' => -2,
                'error_note' => 'Incorrect amount'
            ]);
        }

        // 5. Handle Action States
        if ($action === '0') {
            // Action 0: Prepare
            $isPaid = $isTopup ? ($topupRequest->status === 'paid') : ($order->payment_status === PaymentStatus::PAID);
            if ($isPaid) {
                return response()->json([
                    'error' => -4,
                    'error_note' => 'Already paid'
                ]);
            }

            if ($isTopup ? $topupRequest->status !== 'pending' : !$this->isPayable($order)) {
                return response()->json([
                    'error' => -9,
                    'error_note' => 'Transaction cancelled'
                ]);
            }

            return response()->json([
                'click_trans_id' => $clickTransId,
                'merchant_trans_id' => $merchantTransId,
                'merchant_prepare_id' => $isTopup ? $topupRequest->id : $order->id,
                'error' => 0,
                'error_note' => 'Success'
            ]);
        }

        if ($action === '1') {
            // Action 1: Complete
            $prepareId = $isTopup ? $topupRequest->id : $order->id;
            if ((string) $request->input('merchant_prepare_id') !== (string) $prepareId) {
                return response()->json([
                    'error' => -6,
                    'error_note' => 'Transaction does not exist'
                ]);
            }

            $outcome = $isTopup
                ? $this->completeTopup($topupRequest, $clickTransId, $request)
                : $this->completeOrderPayment($order, $clickTransId, $request);

            if ($outcome === 'already_paid') {
                return response()->json([
                    'error' => -4,
                    'error_note' => 'Already paid'
                ]);
            }

            if ($outcome === 'cancelled') {
                return response()->json([
                    'error' => -9,
                    'error_note' => 'Transaction cancelled'
                ]);
            }

            // A repeated complete for the same click_trans_id gets the same successful answer.
            return response()->json([
                'click_trans_id' => $clickTransId,
                'merchant_trans_id' => $merchantTransId,
                'merchant_confirm_id' => $prepareId,
                'error' => 0,
                'error_note' => $outcome === 'paid' ? 'Success' : 'Already confirmed'
            ]);
        }

        return response()->json([
            'error' => -3,
            'error_note' => 'Action not found'
        ]);
    }

    /**
     * Mark the top-up paid exactly once: 'paid', 'already_confirmed', 'already_paid' or 'cancelled'.
     */
    protected function completeTopup(StoreTopupRequest $topupRequest, string $clickTransId, Request $request): string
    {
        return DB::transaction(function () use ($topupRequest, $clickTransId, $request) {
            $lockedTopup = StoreTopupRequest::where('id', $topupRequest->id)->lockForUpdate()->firstOrFail();

            if ($lockedTopup->status === 'paid') {
                return $lockedTopup->provider_transaction_id === $clickTransId ? 'already_confirmed' : 'already_paid';
            }

            if ($lockedTopup->status !== 'pending') {
                return 'cancelled';
            }

            $lockedTopup->update([
                'status' => 'paid',
                'paid_at' => now(),
                'provider_transaction_id' => $clickTransId,
                'payload' => $request->all(),
            ]);

            app(LedgerService::class)->creditTopup($lockedTopup, 'Click');

            return 'paid';
        });
    }

    /**
     * Mark the order paid exactly once: 'paid', 'already_confirmed', 'already_paid' or 'cancelled'.
     */
    protected function completeOrderPayment(Order $order, string $clickTransId, Request $request): string
    {
        [$outcome, $payment] = DB::transaction(function () use ($order, $clickTransId, $request) {
            // Every completion for this order is serialised on the order row.
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            // Security review F5: a click_trans_id is Click's id within one merchant account (the platform's service or
            // the store's own, the one whose key signed this): looked up there only. A store that recorded a guessed
            // future id on its own order on its own service no longer makes the real Complete of that id for another
            // account's order fail (-9, Click then gives the customer's money back)
            $scope = Payment::merchantScopeOf($lockedOrder);
            $payment = Payment::where('provider', 'click')
                ->where('merchant_scope', $scope)
                ->where('provider_transaction_id', $clickTransId)
                ->lockForUpdate()
                ->first();

            if ($payment && (int) $payment->order_id !== (int) $lockedOrder->id) {
                return ['cancelled', null];
            }

            if ($payment?->status === PaymentStatus::PAID) {
                // Re-fires PaymentPaid below for an order still paid (the listener books everything once)
                return ['already_confirmed', $lockedOrder->payment_status === PaymentStatus::PAID ? $payment : null];
            }

            if ($lockedOrder->payment_status === PaymentStatus::PAID) {
                return ['already_paid', null];
            }

            if (($payment && $payment->status !== PaymentStatus::PENDING) || !$this->isPayable($lockedOrder)) {
                return ['cancelled', null];
            }

            $payment ??= new Payment([
                'order_id' => $lockedOrder->id,
                'store_id' => $lockedOrder->store_id,
                'provider' => 'click',
                'merchant_scope' => $scope,
                'provider_transaction_id' => $clickTransId,
                'amount' => Money::of($request->input('amount'))->toString(),
                'payload' => $request->all(),
            ]);

            $payment->fill([
                'status' => PaymentStatus::PAID,
                'paid_at' => now(),
            ])->save();

            $lockedOrder->update(['payment_status' => PaymentStatus::PAID->value]);

            return ['paid', $payment];
        });

        if ($outcome === 'paid') {
            $this->firePaid($payment);

            $this->queueFiscalData($order, $payment);
        } elseif ($outcome === 'already_confirmed' && $payment !== null) {
            // Go-live review M1: a repeated Complete is how a failed settlement or auto-accept catches up
            $this->firePaid($payment, true);
        }

        return $outcome;
    }

    /**
     * PaymentPaid after the commit (the listener settles a late payment and auto-accepts a new order). The money is
     * taken and the payment committed, so a listener failure is logged and never turns into an HTTP 500 to Click.
     */
    protected function firePaid(Payment $payment, bool $replay = false): void
    {
        try {
            event(new PaymentPaid($payment, $replay));
        } catch (\Throwable $e) {
            Log::error('Click PaymentPaid listener failed after the payment was committed: ' . $e->getMessage(), [
                'payment_id' => $payment->id,
                'order_id' => $payment->order_id,
                'replay' => $replay,
            ]);
        }
    }

    /**
     * Whether a numeric amount has a non-zero digit past the second decimal (a fraction of a tiyin).
     */
    protected function hasSubTiyin(string $amount): bool
    {
        try {
            return BigDecimal::of(trim($amount))->multipliedBy(100)->hasNonZeroFractionalPart();
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * P3-14: Click registers the fiscal receipt from the items a queued job sends it; the Complete answer never
     * waits for it, and a failure to queue it never fails the payment.
     */
    protected function queueFiscalData(Order $order, Payment $payment): void
    {
        try {
            // Wave F: RIZQIM issues this order's receipt itself (the route fixed at checkout): Click is sent no items
            if (\App\Domain\Fiscal\Ofd\MarketplaceFiscalRoute::isOfd($order)) {
                return;
            }
            if (app(OnlineFiscalReceiptBuilder::class)->isEnabled($order->store)) {
                SubmitClickFiscalData::dispatch($payment->id);
            }
        } catch (\Throwable $e) {
            Log::error('Click fiscal data could not be queued: ' . $e->getMessage(), ['payment_id' => $payment->id]);
        }
    }

    protected function findOrder(string $reference): ?Order
    {
        if ($reference === '') {
            return null;
        }

        return Str::isUuid($reference)
            ? Order::where('uuid', $reference)->first()
            : Order::where('short_code', $reference)->first();
    }

    protected function isPayable(Order $order): bool
    {
        // Wave P review: a delivered order whose money was given back is never paid again (StoreRefundReview::moneyWentBack)
        return $order->payment_status !== PaymentStatus::PAID
            && !in_array($order->status, [OrderStatus::CANCELED, OrderStatus::REJECTED, OrderStatus::REFUNDED], true)
            && !StoreRefundReview::moneyWentBack($order);
    }

    /**
     * A store's own key may only confirm money paid into the store's own merchant account;
     * platform-collected orders and top-ups must be signed with the platform key. Review C#2: chosen by the order's
     * `payment_owner` (fixed at checkout), never by the store's current payment account type.
     */
    protected function secretKey(?Order $order): ?string
    {
        return OrderMerchantAccount::secretKey('click', $order);
    }
}

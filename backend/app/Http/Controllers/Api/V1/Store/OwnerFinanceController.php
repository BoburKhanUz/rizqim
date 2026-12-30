<?php

namespace App\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Traits\ApiResponse;
use App\Models\PaymentProvider;
use App\Services\Order\PaymentLinkService;
use App\Services\Payment\PaymentProviderSwitch;
use App\Models\StoreTransaction;
use App\Models\StoreWalletTransaction;
use App\Models\PayoutRequest;
use App\Services\Finance\LedgerService;
use App\Support\Money;
use App\Support\PayoutView;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use App\Enums\UserRole;
use App\Enums\StoreStatus;

#[Group('Owner: finance', "Balans, tranzaksiyalar, pul yechish va to'ldirish (ega).")]
class OwnerFinanceController extends Controller
{
    use ApiResponse;

    /**
     * Get store balance details and recent financial transactions.
     *
     * finance.view (the owner; an owner may grant it to managers), never from a terminal PIN session. The balances are
     * numbers (as since v1); every other amount is a two-decimal string. Card numbers are masked, in notes too.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{debt_balance: float, wallet_balance: float, credit_limit: float, min_payout_reserve: float, payment_account_type: string, commission_rate: float, status: StoreStatus, is_order_locked: bool, ledger_transactions: list<StoreTransaction>, wallet_transactions: list<StoreWalletTransaction>, payout_requests: list<' . PayoutView::LEGACY_SHAPE . '>}}')]
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $store = $user->store;

        if (!$store) {
            return $this->error('Do\'kon topilmadi.', [], 404);
        }

        // Get recent ledger transactions (debt/commission)
        $ledgerTransactions = StoreTransaction::where('store_id', $store->id)
            // Owner decision 3's addition: a referral bonus the platform paid never moved the store's money
            ->where('type', '!=', \App\Enums\StoreTransactionType::REFERRAL_BONUS->value)
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get();

        // Get recent wallet transactions (online settlements/withdrawals)
        $walletTransactions = StoreWalletTransaction::where('store_id', $store->id)
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get();

        // Get recent payout requests
        $payoutRequests = PayoutRequest::where('store_id', $store->id)
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get();

        return $this->success([
            'debt_balance' => (float) $store->debt_balance,
            'wallet_balance' => (float) $store->wallet_balance,
            'credit_limit' => (float) $store->credit_limit,
            'min_payout_reserve' => (float) ($store->min_payout_reserve ?? 100000.00),
            'payment_account_type' => $store->payment_account_type,
            'commission_rate' => (float) $store->commissionRate(), // P1-23: the rate actually charged (tariff plan or the store's own)
            'status' => $store->status->value ?? $store->status,
            'is_order_locked' => $store->is_order_locked,
            // P2-30: a payout's wallet row notes the card it went to; never the full number
            'ledger_transactions' => $ledgerTransactions->each(fn (StoreTransaction $row) => $row->setAttribute('notes', PayoutView::maskCardsIn($row->notes))),
            'wallet_transactions' => $walletTransactions->each(fn (StoreWalletTransaction $row) => $row->setAttribute('notes', PayoutView::maskCardsIn($row->notes))),
            'payout_requests' => $payoutRequests->map(fn (PayoutRequest $payout) => PayoutView::presentLegacy($payout))->values(),
        ]);
    }

    /**
     * Create a new payout request.
     *
     * Answers the request in the shape of GET /owner/payouts (card masked), never the stored card number. An
     * `Idempotency-Key` header (one per form attempt) makes a retry safe: the same key with the same body within 24
     * hours returns the first answer (header `Idempotent-Replayed: true`) and creates nothing; with another body 409.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PayoutView::LEGACY_SHAPE . '}')]
    public function requestPayout(Request $request, LedgerService $ledger): JsonResponse
    {
        $user = $request->user();

        if ($user->role !== UserRole::OWNER) {
            return $this->error('Ruxsat etilmagan', [], 403);
        }

        $store = $user->store;

        if (!$store) {
            return $this->error('Do\'kon topilmadi.', [], 404);
        }

        if (is_string($request->input('card_number'))) {
            $request->merge(['card_number' => preg_replace('/\s+/', '', $request->input('card_number'))]);
        }

        // Audit au1: the amount columns hold 12 digits: more (or a fraction of a tiyin) is a 422, never a server error
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1000', 'max:9999999999', 'regex:/^\d+(\.\d{1,2})?$/'],
            'card_number' => 'required|string|digits:16',
            'notes' => 'nullable|string|max:500',
        ], [
            'card_number.digits' => 'Karta raqami 16 ta raqamdan iborat bo\'lishi kerak.',
        ]);

        try {
            // Audit au4 F6: the Idempotency-Key is marked used in the transaction that creates the request, so a retry
            // after a lost answer never creates a second one (IdempotencyService::markApplied)
            $payout = \Illuminate\Support\Facades\DB::transaction(function () use ($request, $ledger, $store, $data) {
                $payout = $ledger->requestPayout($store, Money::of($data['amount']), $data['card_number'], $data['notes'] ?? null);
                app(\App\Services\Idempotency\IdempotencyService::class)->markApplied($request);

                return $payout;
            });
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), [], 422);
        }

        return $this->success(PayoutView::presentLegacy($payout), 'Pul yechish so\'rovi muvaffaqiyatli yuborildi.');
    }

    /**
     * Initiate a store balance top-up payment.
     *
     * P4-32: 422 with `code` payment_provider_inactive when the RIZQIM team switched the provider off (Tizim → To'lov
     * tizimlari), `payment_provider_unconfigured` when the platform's merchant ids for it are not set (nothing is
     * created). In test mode Payme opens its sandbox checkout. The payment returns to the partner panel's Moliya page
     * (PARTNER_WEB_URL).
     */
    public function initiateTopup(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->role !== UserRole::OWNER) {
            return $this->error('Ruxsat etilmagan', [], 403);
        }

        $store = $user->store;

        if (!$store) {
            return $this->error('Do\'kon topilmadi.', [], 404);
        }

        // Audit au1: the amount columns hold 12 digits: more (or a fraction of a tiyin) is a 422, never a server error
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1000', 'max:9999999999', 'regex:/^\d+(\.\d{1,2})?$/'],
            'provider' => 'required|string|in:click,payme',
        ]);

        $amount = Money::of($data['amount']);
        $provider = $data['provider'];

        // P4-32: a provider the RIZQIM team switched off takes no new top-ups (one already started is still confirmed)
        $providers = app(PaymentProviderSwitch::class);
        if (!$providers->isActive($provider)) {
            $message = PaymentProviderSwitch::inactiveMessage($provider);

            return response()->json([
                'success' => false,
                'message' => $message,
                'code' => PaymentProviderSwitch::INACTIVE_CODE,
                'errors' => ['provider' => [$message]],
                'data' => ['reason' => PaymentProviderSwitch::INACTIVE_CODE, 'payment_method' => $provider, 'errors' => ['provider' => [$message]]],
            ], 422);
        }

        // Go-live review M2: a top-up is paid to the platform's merchant account; without its ids the link opens nothing
        PaymentLinkService::assertPlatformConfigured($provider, 'provider', ['store_id' => $store->id, 'flow' => 'topup']);

        // Create a pending top-up request
        $topupRequest = \App\Models\StoreTopupRequest::create([
            'store_id' => $store->id,
            'amount' => $amount->toString(),
            'provider' => $provider,
            'status' => 'pending',
        ]);

        // Paid to the platform merchant (top-ups are always the platform's), back to the partner panel's Moliya page
        $returnUrl = PaymentProviderSwitch::topupReturnUrl();
        $paymentUrl = $provider === 'click'
            ? $providers->clickUrl(
                PaymentProvider::platformCredential('click', 'service_id'),
                PaymentProvider::platformCredential('click', 'merchant_id'),
                $amount,
                "topup_{$topupRequest->uuid}",
                $returnUrl,
            )
            : $providers->paymeUrl(PaymentProvider::platformCredential('payme', 'merchant_id'), $amount->toTiyin(), "topup_{$topupRequest->uuid}", $returnUrl);

        return $this->success([
            'topup_uuid' => $topupRequest->uuid,
            'payment_url' => $paymentUrl,
        ], 'Top-up initiated successfully.');
    }
}

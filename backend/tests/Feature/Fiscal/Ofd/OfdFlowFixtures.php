<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Domain\Fiscal\FiscalService;
use App\Domain\Fiscal\Ofd\Emulator\OfdEmulator;
use App\Domain\Fiscal\Ofd\MarketplaceFiscalRoute;
use App\Domain\Fiscal\Ofd\OfdMarketplace;
use App\Domain\Fiscal\Ofd\OfdSigner;
use App\Domain\Fiscal\Ofd\OfdTerminals;
use App\Models\FiscalReceipt;
use App\Models\OfdMarketplaceReceipt;
use App\Models\OfdTerminal;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\ManagementFixtures;
use Tests\Support\OfdTestPki;

/**
 * Wave F step C1: a real checkout of a fiscal-mode store switched on for RIZQIM's marketplace receipts, paid through
 * Click or Payme into the platform's account, with the real fiscal core and the OFD emulator behind Http::fake (no
 * network; the VFM key and certificate are made when the test runs, in a temporary directory).
 */
trait OfdFlowFixtures
{
    use ManagementFixtures;

    protected OfdTestPki $pki;

    protected OfdEmulator $emulator;

    protected OfdTerminal $terminal;

    protected string $ofdKeyDir = '';

    protected string $clickSecret = 'platform_click_secret';

    protected string $paymeKey = 'platform_payme_key';

    protected function setUpOfdFlow(bool $enabled = true): void
    {
        config([
            'services.click.secret_key' => $this->clickSecret,
            'services.click.service_id' => '32104',
            'services.click.merchant_user_id' => '41234',
            'services.payme.secret_key' => $this->paymeKey,
        ]);
        $this->setUpManagement();
        $this->product->forceFill(['mxik_code' => '10202001001000001', 'package_code' => '1503985'])->save();
        $this->switchStoreOn($this->store, '305123456');

        $this->ofdKeyDir = sys_get_temp_dir() . '/ofd-flow-' . bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->ofdKeyDir, 0700);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->ofdKeyDir));
        config([
            'fiscal.ofd_marketplace.enabled' => $enabled,
            'fiscal.ofd_marketplace.environment' => OfdMarketplace::ENV_EMULATOR,
            'fiscal.ofd_marketplace.base_url' => 'https://ofd-emulator.test',
            'fiscal.ofd_marketplace.key_dir' => $this->ofdKeyDir,
        ]);

        $this->pki = OfdTestPki::make();
        // Before any other fake: the emulator answers the OFD address only and leaves every other URL to later fakes
        $this->pki->fakeHttp();
        $this->emulator = app(OfdEmulator::class);
        $this->terminal = $this->installTerminal();
    }

    /**
     * A VFM certificate from the emulator's authority, its key in the key directory, installed and made active.
     */
    protected function installTerminal(string $environment = OfdMarketplace::ENV_EMULATOR): OfdTerminal
    {
        $issued = $this->pki->issue();
        $name = 'key-' . strtolower($issued['terminal_id']);
        file_put_contents("{$this->ofdKeyDir}/{$name}" . OfdSigner::KEY_EXTENSION, $issued['key']);
        chmod("{$this->ofdKeyDir}/{$name}" . OfdSigner::KEY_EXTENSION, 0600);

        $terminals = app(OfdTerminals::class);
        $terminals->install($issued['certificate'], $environment, $name);

        return $terminals->activate($issued['terminal_id']);
    }

    /**
     * Fiscal mode on, the marketplace receipts switched on by the RIZQIM team, Payme enabled beside Click.
     */
    protected function switchStoreOn(Store $store, string $tin, bool $marketplace = true): void
    {
        $store->forceFill([
            'tin' => $tin,
            'tax_regime' => 'vat',
            'fiscal_settings' => ['enabled' => true, 'driver' => 'sandbox', 'ofd_marketplace' => ['enabled' => $marketplace]],
            'payment_settings' => array_merge($store->payment_settings ?? [], ['payme' => ['enabled' => true]]),
        ])->save();
    }

    /**
     * 2 × 50 000 = 100 000 so'm, pickup, the route decided by the real checkout.
     */
    protected function ofdOrder(string $method = 'click', int $quantity = 2): Order
    {
        $order = $this->checkout($this->customer, $quantity, $method);
        $this->assertSame(MarketplaceFiscalRoute::OFD_MARKETPLACE, $order->fresh()->fiscal_route, 'the checkout routes this order to the OFD');

        return $order;
    }

    protected function completeClick(Order $order, string $clickTransId = '1946296773'): TestResponse
    {
        $amount = number_format((float) $order->total_price, 2, '.', '');
        $signTime = '2026-12-22 12:00:00';

        return $this->postJson('/api/v1/payments/click/webhook', [
            'click_trans_id' => $clickTransId,
            'service_id' => '32104',
            'click_paydoc_id' => '555',
            'merchant_trans_id' => $order->uuid,
            'merchant_prepare_id' => $order->id,
            'amount' => $amount,
            'action' => 1,
            'error' => 0,
            'error_note' => 'Success',
            'sign_time' => $signTime,
            'sign_string' => md5($clickTransId . '32104' . $this->clickSecret . $order->uuid . $order->id . $amount . '1' . $signTime),
        ]);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    protected function payme(string $method, array $params): TestResponse
    {
        return $this->postJson('/api/v1/payments/payme/webhook', ['jsonrpc' => '2.0', 'id' => 7, 'method' => $method, 'params' => $params],
            ['Authorization' => 'Basic ' . base64_encode('Paycom:' . $this->paymeKey)]);
    }

    protected function payWithPayme(Order $order, string $transaction = '61396aaed8b87a4c215ae556'): Payment
    {
        $amount = (int) round((float) $order->total_price * 100);
        $this->payme('CreateTransaction', ['id' => $transaction, 'time' => now()->getTimestampMs(), 'amount' => $amount, 'account' => ['order_id' => $order->uuid]])
            ->assertJsonPath('result.state', 1);
        $this->payme('PerformTransaction', ['id' => $transaction])->assertJsonPath('result.state', 2);

        return Payment::where('provider', 'payme')->where('provider_transaction_id', $transaction)->sole();
    }

    protected function clickPayment(string $clickTransId = '1946296773'): Payment
    {
        return Payment::where('provider', 'click')->where('provider_transaction_id', $clickTransId)->sole();
    }

    /**
     * @return Collection<int, FiscalReceipt>
     */
    protected function receiptsOf(Order $order, ?string $type = null): Collection
    {
        return FiscalReceipt::where('subject_type', 'order')->where('subject_id', $order->id)
            ->when($type !== null, fn ($query) => $query->where('type', $type))
            ->orderBy('id')->get();
    }

    /**
     * The journal rows (one per receipt and number) of the active VFM, oldest first.
     *
     * @return Collection<int, OfdMarketplaceReceipt>
     */
    protected function journal(): Collection
    {
        return OfdMarketplaceReceipt::orderBy('id')->get();
    }

    /**
     * How many documents the emulator registered on the active VFM (numbers 1…n without a gap).
     */
    protected function registeredAtOfd(): int
    {
        $count = 0;
        while ($this->emulator->accepted($this->terminal->terminal_id, $count + 1) !== null) {
            $count++;
        }

        return $count;
    }

    /**
     * The ReceiptInfo of number $seq as it was signed and sent (the journal's copy), once the emulator registered it.
     *
     * @return array<string, mixed>
     */
    protected function registered(int $seq): array
    {
        $this->assertNotNull($this->emulator->accepted($this->terminal->terminal_id, $seq), "the OFD holds receipt {$seq}");
        $row = OfdMarketplaceReceipt::where('terminal_id', $this->terminal->terminal_id)->where('receipt_seq', $seq)->sole();

        return json_decode((string) $row->request_json, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * The scheduler's sweep (fiscal:retry-pending), after $minutes have passed.
     */
    protected function sweepAfter(int $minutes): void
    {
        $this->travel($minutes)->minutes();
        app(FiscalService::class)->sweep();
    }

    protected function clickHttpSent(): int
    {
        return Http::recorded(fn ($request) => str_contains($request->url(), 'click.uz'))->count();
    }

    protected function platformMember(string $name): User
    {
        $member = new User();
        $member->forceFill([
            'name' => $name,
            'email' => strtolower($name) . '@rizqim.test',
            'password' => bcrypt('password'),
            'platform_role' => \App\Enums\PlatformRole::SUPERADMIN,
        ])->save();

        return $member->refresh();
    }
}

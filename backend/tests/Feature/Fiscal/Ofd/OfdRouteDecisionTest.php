<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Domain\Fiscal\Ofd\MarketplaceFiscalRoute;
use App\Domain\Fiscal\Ofd\OfdTerminals;
use App\Enums\OrderChannel;
use App\Models\OfdTerminal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Wave F step C1 (design 2.1, 5.2): orders.fiscal_route is decided once, at checkout. `ofd_marketplace` only for a
 * marketplace order paid online into the platform's account by a listed method, of a fiscal-mode store switched on for
 * the marketplace receipts, while the master switch is on and a VFM certificate is active and valid; everything else
 * is `payment_provider` (today's path), and deciding never fails a checkout.
 */
class OfdRouteDecisionTest extends TestCase
{
    use OfdFlowFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOfdFlow();
    }

    private function decide(string $method = 'click', string $owner = 'PLATFORM', OrderChannel $channel = OrderChannel::TELEGRAM): string
    {
        return app(MarketplaceFiscalRoute::class)->decide($this->store->fresh(), $method, $owner, $channel);
    }

    public function test_a_checkout_paid_online_into_the_platform_account_is_routed_to_the_ofd(): void
    {
        $this->assertSame('ofd_marketplace', $this->checkout($this->customer, 1, 'click')->fresh()->fiscal_route);
        $this->assertSame('ofd_marketplace', $this->checkout($this->customer, 1, 'payme')->fresh()->fiscal_route);
        // The three methods of v1, from either customer app
        foreach (['click', 'payme', 'paylov'] as $method) {
            $this->assertSame('ofd_marketplace', $this->decide($method));
            $this->assertSame('ofd_marketplace', $this->decide($method, 'PLATFORM', OrderChannel::MOBILE));
        }

        // The route is the server's own business: no API shows it
        $this->assertArrayNotHasKey('fiscal_route', $this->checkout($this->customer, 1, 'click')->fresh()->toArray());
    }

    public function test_with_the_master_switch_off_every_order_keeps_the_provider_path_and_nothing_is_read(): void
    {
        config(['fiscal.ofd_marketplace.enabled' => false]);
        $terminals = $this->mock(OfdTerminals::class);
        $terminals->shouldNotReceive('ready');

        $this->assertSame('payment_provider', $this->checkout($this->customer, 1, 'click')->fresh()->fiscal_route);
        $this->assertSame('payment_provider', $this->checkout($this->customer, 1, 'payme')->fresh()->fiscal_route);
        $this->assertSame('payment_provider', $this->checkout($this->customer, 1, 'cash')->fresh()->fiscal_route);
    }

    public function test_cash_and_keshbek_orders_are_never_routed_to_the_ofd(): void
    {
        $this->assertSame('payment_provider', $this->checkout($this->customer, 1, 'cash')->fresh()->fiscal_route);

        $rich = $this->makeCustomer(500000);
        $keshbek = $this->checkout($rich, 1, 'keshbek')->fresh();
        $this->assertSame(['PLATFORM', 'payment_provider'], [$keshbek->payment_owner, $keshbek->fiscal_route]);

        // Even with the methods list widened by mistake
        config(['fiscal.ofd_marketplace.methods' => ['click', 'payme', 'paylov', 'cash', 'keshbek']]);
        $this->assertSame('payment_provider', $this->decide('cash', 'STORE'));
        $this->assertSame('payment_provider', $this->decide('cash'));
        $this->assertSame('payment_provider', $this->decide('keshbek'));
    }

    public function test_money_paid_into_the_stores_own_account_stays_with_the_payment_provider(): void
    {
        $this->store->forceFill([
            'payment_account_type' => 'own_account',
            'payment_settings' => array_merge($this->store->payment_settings, ['payme' => ['enabled' => true, 'merchant_id' => 'own-cashbox', 'secret_key' => 'store_payme_key']]),
        ])->save();

        $own = $this->checkout($this->customer, 1, 'payme')->fresh();
        $this->assertSame(['STORE', 'payment_provider'], [$own->payment_owner, $own->fiscal_route]);
        // Click has no own credentials here: the platform collects it, so RIZQIM receipts it
        $platform = $this->checkout($this->customer, 1, 'click')->fresh();
        $this->assertSame(['PLATFORM', 'ofd_marketplace'], [$platform->payment_owner, $platform->fiscal_route]);
    }

    public function test_each_missing_condition_alone_keeps_the_provider_path(): void
    {
        $this->assertSame('ofd_marketplace', $this->decide());

        // A method off the list, a till order
        config(['fiscal.ofd_marketplace.methods' => ['payme']]);
        $this->assertSame('payment_provider', $this->decide('click'));
        config(['fiscal.ofd_marketplace.methods' => ['click', 'payme', 'paylov']]);
        $this->assertSame('payment_provider', $this->decide('uzum'));
        foreach ([OrderChannel::POS_HALL, OrderChannel::POS_TAKEAWAY, OrderChannel::AGGREGATOR] as $channel) {
            $this->assertSame('payment_provider', $this->decide('click', 'PLATFORM', $channel));
        }

        // The store: not switched on by the RIZQIM team, or fiscal receipts off
        $this->switchStoreOn($this->store, '305123456', false);
        $this->assertSame('payment_provider', $this->decide());
        $this->store->forceFill(['fiscal_settings' => ['enabled' => true, 'driver' => 'sandbox']])->save();
        $this->assertSame('payment_provider', $this->decide());
        $this->store->forceFill(['fiscal_settings' => ['enabled' => false, 'ofd_marketplace' => ['enabled' => true]]])->save();
        $this->assertSame('payment_provider', $this->decide());
        $this->store->forceFill(['fiscal_settings' => null])->save();
        $this->assertSame('payment_provider', $this->decide());
        $this->switchStoreOn($this->store, '305123456');
        $this->assertSame('ofd_marketplace', $this->decide());

        // The certificate: of another environment, expired, retired, none
        config(['fiscal.ofd_marketplace.environment' => 'test']);
        $this->assertSame('payment_provider', $this->decide());
        config(['fiscal.ofd_marketplace.environment' => 'emulator']);
        OfdTerminal::whereKey($this->terminal->id)->update(['not_after' => now()->subDay()]);
        $this->assertSame('payment_provider', $this->decide());
        OfdTerminal::whereKey($this->terminal->id)->update(['not_after' => now()->addYear(), 'status' => OfdTerminal::RETIRED]);
        $this->assertSame('payment_provider', $this->decide());
        OfdTerminal::query()->delete();
        $this->assertSame('payment_provider', $this->checkout($this->customer, 1, 'click')->fresh()->fiscal_route);
    }

    public function test_a_store_the_komitent_check_found_missing_or_one_without_a_tin_keeps_the_provider_path(): void
    {
        $komitent = function (?string $status): void {
            $settings = $this->store->fresh()->fiscal_settings;
            $settings['ofd_marketplace'] = array_filter(['enabled' => true, 'komitent_status' => $status], fn ($value) => $value !== null);
            $this->store->forceFill(['fiscal_settings' => $settings])->save();
        };

        // Never checked yet, found registered, or confirmed by hand: RIZQIM's own receipt
        foreach ([null, 'registered', 'manual'] as $status) {
            $komitent($status);
            $this->assertSame('ofd_marketplace', $this->decide(), (string) $status);
        }

        // The nightly check says the tax committee does not know the store as RIZQIM's komitent: back to the provider
        $komitent('missing');
        $this->assertSame('payment_provider', $this->decide());
        $this->assertSame('payment_provider', $this->checkout($this->customer, 1, 'click')->fresh()->fiscal_route);

        // Registered again
        $komitent('registered');
        $this->assertSame('ofd_marketplace', $this->checkout($this->customer, 1, 'click')->fresh()->fiscal_route);

        // No TIN or PINFL to put on the receipt as the komitent
        $this->store->forceFill(['tin' => null, 'tax_number' => null])->save();
        $this->assertSame('payment_provider', $this->decide());
        $this->store->forceFill(['tin' => '12345'])->save();
        $this->assertSame('payment_provider', $this->decide());
        $this->store->forceFill(['tin' => null, 'tax_number' => '30512345678901'])->save();
        $this->assertSame('ofd_marketplace', $this->decide());
    }

    public function test_a_failure_while_deciding_never_fails_the_checkout(): void
    {
        Log::spy();
        $this->mock(OfdTerminals::class, fn ($mock) => $mock->shouldReceive('ready')->andThrow(new \RuntimeException('the terminals table is away')));

        $order = DB::transaction(fn () => $this->checkout($this->customer, 1, 'click'));

        $this->assertSame('payment_provider', $order->fresh()->fiscal_route);
        Log::shouldHaveReceived('error')->withArgs(fn (string $message) => str_starts_with($message, 'OFD marketplace route could not be decided'))->once();
    }
}

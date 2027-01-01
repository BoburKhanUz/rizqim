<?php

namespace Tests\Feature\Fiscal;

use App\Domain\Fiscal\Gateways\SandboxFiscalGateway;
use App\Domain\Pos\Billing\ReceiptBootstrapSection;
use App\Domain\Pos\Setup\PosBootstrap;
use App\Domain\Pos\Setup\PosBootstrapContributor;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Device;
use App\Models\Store;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\PosSetupFixtures;
use Tests\TestCase;

/**
 * The `receipt` section of GET /pos/bootstrap: the till knows before a sale whether its receipt will be a real fiscal one
 * (the word of the driver the receipt would go to, so it always agrees with the receipt's `non_fiscal`), and the seller
 * it names, without a sole proprietor's personal number.
 */
class ReceiptBootstrapTest extends TestCase
{
    use PosSetupFixtures;
    use RefreshDatabase;
    use RefusedReceiptFixtures;

    private string $token;

    private Device $till;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpRefused();
        [$this->token, $this->till] = $this->terminalSession($this->makeStaff(UserRole::CASHIER, $this->branch));
    }

    /**
     * @return array<string, mixed>
     */
    private function section(): array
    {
        return $this->bearerJson('GET', '/api/v1/pos/bootstrap', $this->token)->assertOk()->json('data.receipt');
    }

    /** The bootstrap's word, checked against the receipt of a sale made on this till at the same moment. */
    private function assertFiscal(bool $expected, string $case): void
    {
        $this->assertSame($expected, $this->section()['fiscal'], $case);

        $receipt = $this->receipt($this->issuer()->issue($this->document(key: "sale-{$case}", deviceId: (int) $this->till->id))->receiptUuid);
        $this->assertSame('issued', $receipt->status->value, $case);
        $this->assertSame($expected, !$receipt->non_fiscal, $case);
    }

    public function test_fiscal_is_what_the_receipt_of_a_sale_closed_now_turns_out_to_be(): void
    {
        $this->assertFiscal(true, 'a provider with legal force');

        // Changed in the panel: the next bootstrap says so
        $this->useDriver('sandbox');
        $this->assertFiscal(false, 'sandbox');
        $this->useDriver('null');
        $this->assertFiscal(false, 'demo');
        $this->store->forceFill(['fiscal_settings' => ['enabled' => false, 'driver' => 'scripted']])->save();
        $this->assertFiscal(false, 'fiscal mode off');
        $this->store->forceFill(['fiscal_settings' => null])->save();
        $this->assertFiscal(false, 'never set');
    }

    public function test_a_smart_kassa_answers_for_its_own_driver(): void
    {
        $this->app->instance('real-kassa', new class extends SandboxFiscalGateway {
            public function hasLegalForce(Store $store): bool
            {
                return true;
            }
        });
        config(['fiscal.drivers.kassa' => 'real-kassa']);
        $this->store->forceFill(['fiscal_settings' => ['enabled' => true, 'driver' => 'sandbox', 'smart_kassa_driver' => 'kassa']])->save();
        $this->assertFiscal(false, 'an ordinary till');

        $this->till->forceFill(['smart_kassa' => true, 'fiscal_kassa_id' => '301234567-0001'])->save();
        $this->assertFiscal(true, 'its own kassa');

        $this->till->forceFill(['fiscal_kassa_id' => '309999999-0001'])->save();
        $this->assertFiscal(false, "another taxpayer's kassa");
    }

    public function test_a_default_driver_that_does_not_exist_does_not_stop_the_till(): void
    {
        config(['fiscal.default_driver' => 'nobody']);
        $this->store->forceFill(['fiscal_settings' => ['enabled' => true]])->save();

        $this->assertFalse($this->section()['fiscal']);
    }

    public function test_the_seller_is_the_store_s_and_a_personal_number_never_leaves(): void
    {
        $this->store->forceFill(['legal_name' => ' Lifecycle MCHJ ', 'tin' => '301234567', 'tax_number' => '309999999'])->save();
        $this->assertSame(['fiscal' => true, 'legal_name' => 'Lifecycle MCHJ', 'tin' => '301234567'], $this->section());

        // An older store: its number is only in tax_number
        $this->store->forceFill(['tin' => null])->save();
        $this->assertSame('309999999', $this->section()['tin']);

        // A sole proprietor's JShShIR (14 digits): only tax_number can hold one
        $this->store->forceFill(['legal_name' => '', 'tax_number' => '31234567890123'])->save();
        $response = $this->bearerJson('GET', '/api/v1/pos/bootstrap', $this->token)->assertOk();
        $this->assertSame(['fiscal' => true, 'legal_name' => null, 'tin' => null], $response->json('data.receipt'));
        $this->assertStringNotContainsString('31234567890123', (string) $response->getContent());
    }

    public function test_the_section_asks_the_database_for_nothing(): void
    {
        $handed = null;
        $see = function (Branch $branch) use (&$handed) {
            $handed = $branch;
        };
        $this->app->bind('test.receipt-branch', fn () => new class($see) implements PosBootstrapContributor {
            public function __construct(private readonly Closure $see) {}

            public function contribute(User $user, Branch $branch, ?Device $device): array
            {
                ($this->see)($branch);

                return [];
            }
        });
        $this->app->tag('test.receipt-branch', PosBootstrap::CONTRIBUTORS);
        $this->section();
        $this->assertInstanceOf(Branch::class, $handed);

        // The branch as the bootstrap hands it to its sections carries the store already read
        DB::enableQueryLog();
        app(ReceiptBootstrapSection::class)->contribute($this->owner, $handed, $this->till);
        $this->assertSame([], DB::getQueryLog());
    }
}

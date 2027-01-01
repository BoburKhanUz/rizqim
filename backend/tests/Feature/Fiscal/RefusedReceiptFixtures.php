<?php

namespace Tests\Feature\Fiscal;

use App\Domain\Fiscal\FiscalDocument;
use App\Domain\Fiscal\FiscalException;
use App\Domain\Fiscal\FiscalService;
use App\Domain\Fiscal\Gateways\FiscalGateway;
use App\Domain\Fiscal\Gateways\FiscalGatewayException;
use App\Domain\Fiscal\Gateways\FiscalProviderResponse;
use App\Domain\Fiscal\Gateways\FiscalStatusQuery;
use App\Models\FiscalReceipt;
use App\Models\Store;
use Closure;
use Tests\Feature\FiscalFixtures;

/**
 * A store whose provider answers what the test says: the next answers of register() and of status(), and what was
 * asked in which order. `scripted` answers "do you have this id", `scripted_mute` is a provider without that question.
 */
trait RefusedReceiptFixtures
{
    use FiscalFixtures;

    protected const NEW_MXIK = '10202001001000009';

    protected ScriptedGateway $gateway;

    protected function setUpRefused(): void
    {
        $this->setUpFiscal();
        $this->gateway = new ScriptedGateway();
        $this->app->instance('scripted-gateway', $this->gateway);
        $this->app->instance('scripted-mute-gateway', new class($this->gateway) implements FiscalGateway {
            public function __construct(private readonly ScriptedGateway $inner) {}

            public function register(FiscalReceipt $receipt, FiscalDocument $document, Store $store): FiscalProviderResponse
            {
                return $this->inner->register($receipt, $document, $store);
            }

            public function status(FiscalReceipt $receipt, Store $store): ?FiscalProviderResponse
            {
                return null;
            }

            public function hasLegalForce(Store $store): bool
            {
                return true;
            }
        });
        config(['fiscal.drivers.scripted' => 'scripted-gateway', 'fiscal.drivers.scripted_mute' => 'scripted-mute-gateway']);
        $this->useDriver('scripted');
    }

    protected function useDriver(string $driver): void
    {
        $this->store->forceFill(['fiscal_settings' => ['enabled' => true, 'driver' => $driver]])->save();
    }

    protected function service(): FiscalService
    {
        return app(FiscalService::class);
    }

    /**
     * A sale the provider refused cleanly (or, with $answer, one that ended another way).
     */
    protected function refusedSale(?Closure $answer = null, ?FiscalDocument $document = null): FiscalReceipt
    {
        $this->gateway->answers[] = $answer ?? ScriptedGateway::refuse('MXIK topilmadi');

        return $this->receipt($this->issuer()->issue($document ?? $this->document(key: 'sale-1'))->receiptUuid);
    }

    protected function assertRefused(string $reason, int $status, Closure $call): FiscalException
    {
        try {
            $call();
        } catch (FiscalException $e) {
            $this->assertSame([$reason, $status], [$e->reason, $e->status], $e->getMessage());

            return $e;
        }
        $this->fail("Expected FiscalException {$reason}");
    }
}

class ScriptedGateway implements FiscalStatusQuery
{
    /** @var list<Closure(FiscalReceipt, FiscalDocument): FiscalProviderResponse> what register() does next; then it registers */
    public array $answers = [];

    /** @var (Closure(FiscalReceipt): (FiscalProviderResponse|null))|null what status() answers; null: "I do not have it" */
    public ?Closure $status = null;

    /** @var list<string> what was asked: `register:{first line's mxik}` or `status` */
    public array $asked = [];

    public function register(FiscalReceipt $receipt, FiscalDocument $document, Store $store): FiscalProviderResponse
    {
        $this->asked[] = 'register:' . $document->lines[0]->mxikCode;
        $answer = array_shift($this->answers);

        return $answer !== null ? $answer($receipt, $document) : self::registered();
    }

    public function status(FiscalReceipt $receipt, Store $store): ?FiscalProviderResponse
    {
        $this->asked[] = 'status';

        return $this->status !== null ? ($this->status)($receipt) : null;
    }

    public function hasLegalForce(Store $store): bool
    {
        return true;
    }

    public static function registered(string $number = '77'): FiscalProviderResponse
    {
        return new FiscalProviderResponse(fiscalSign: '000000000042', receiptNumber: $number, qrUrl: 'https://example.test/q', terminalId: 'VK-1');
    }

    public static function refuse(string $message = 'Rad etildi'): Closure
    {
        return fn () => throw FiscalGatewayException::rejected($message);
    }

    public static function silent(): Closure
    {
        return fn () => throw FiscalGatewayException::unavailable('Javob kelmadi');
    }
}

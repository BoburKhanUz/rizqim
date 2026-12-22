<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Domain\Fiscal\Ofd\Emulator\EmulatorDirectory;
use App\Domain\Fiscal\Ofd\Emulator\OfdEmulator;
use App\Domain\Fiscal\Ofd\OfdMarketplace;
use App\Domain\Fiscal\Ofd\OfdSigner;
use App\Domain\Fiscal\Ofd\OfdTerminals;
use App\Models\OfdMarketplaceReceipt;
use App\Models\OfdTerminal;
use App\Models\Product;
use App\Models\Store;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\Feature\ManagementFixtures;
use Tests\Support\OfdTestPki;

/**
 * Wave F step C2: a store, a VFM whose key and certificate are made when the test runs (the emulator's own authority,
 * a temporary key directory) and the OFD emulator behind Http::fake for the OFD address and the helper APIs under it.
 * No network and no key or certificate anywhere in the repository.
 */
trait OfdOpsFixtures
{
    use ManagementFixtures;

    protected const COMMISSIONER_TIN = '309876543';

    protected const STORE_TIN = '305123456';

    protected const DISH_MXIK = '10202001001000001';

    protected const DISH_PACKAGE = '1503985';

    protected const OFD_URL = 'https://ofd-emulator.test';

    protected OfdTestPki $pki;

    protected OfdEmulator $emulator;

    protected EmulatorDirectory $directory;

    protected string $ofdKeyDir = '';

    protected function setUpOfdOps(bool $enabled = true): void
    {
        $this->setUpManagement();
        $this->product->forceFill(['mxik_code' => self::DISH_MXIK, 'package_code' => self::DISH_PACKAGE])->save();
        $this->switchOn($this->store);

        $this->ofdKeyDir = sys_get_temp_dir() . '/ofd-ops-' . bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->ofdKeyDir, 0700);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->ofdKeyDir));
        config([
            'fiscal.ofd_marketplace.enabled' => $enabled,
            'fiscal.ofd_marketplace.environment' => OfdMarketplace::ENV_EMULATOR,
            'fiscal.ofd_marketplace.base_url' => self::OFD_URL,
            'fiscal.ofd_marketplace.key_dir' => $this->ofdKeyDir,
            'fiscal.ofd_marketplace.txkm.commissioner_tin' => self::COMMISSIONER_TIN,
            'fiscal.ofd_marketplace.txkm.login' => null,
            'fiscal.ofd_marketplace.txkm.password' => null,
        ]);

        $this->pki = OfdTestPki::make();
        $this->pki->fakeHttp();
        $this->emulator = app(OfdEmulator::class);
        $this->directory = app(EmulatorDirectory::class);
    }

    /**
     * A VFM certificate from the emulator's authority with its key in the key directory, installed and (unless told
     * otherwise) made active.
     */
    protected function installTerminal(?string $terminalId = null, bool $activate = true, string $environment = OfdMarketplace::ENV_EMULATOR): OfdTerminal
    {
        $issued = $this->pki->issue($terminalId);
        $name = 'key-' . strtolower($issued['terminal_id']);
        file_put_contents($this->keyFile($name), $issued['key']);
        chmod($this->keyFile($name), 0600);

        $terminals = app(OfdTerminals::class);
        $terminal = $terminals->install($issued['certificate'], $environment, $name);

        return $activate ? $terminals->activate($issued['terminal_id']) : $terminal;
    }

    protected function keyFile(string $name): string
    {
        return "{$this->ofdKeyDir}/{$name}" . OfdSigner::KEY_EXTENSION;
    }

    /**
     * Fiscal mode on and the marketplace receipts switched on by the RIZQIM team.
     *
     * @param  array<string, mixed>  $marketplace  the stores.fiscal_settings.ofd_marketplace object
     */
    protected function switchOn(Store $store, ?string $tin = self::STORE_TIN, string $regime = 'vat', array $marketplace = ['enabled' => true]): Store
    {
        // stores.tin holds a 9-digit STIR; a sole proprietor's 14-digit JShShIR lives in tax_number
        $pinfl = $tin !== null && strlen($tin) === 14;
        $store->forceFill([
            'tin' => $pinfl ? null : $tin,
            'tax_number' => $pinfl ? $tin : null,
            'tax_regime' => $regime,
            'fiscal_settings' => ['enabled' => true, 'driver' => 'sandbox', 'ofd_marketplace' => $marketplace],
        ])->save();

        return $store;
    }

    protected function dish(string $name, ?string $mxik, ?string $package): Product
    {
        return Product::create([
            'store_id' => $this->store->id,
            'category_id' => $this->product->category_id,
            'name' => $name,
            'slug' => Str::slug($name) . '-' . Str::random(5),
            'status' => 'active',
            'mxik_code' => $mxik,
            'package_code' => $package,
        ]);
    }

    /** A moment of the Tashkent day $daysAgo days back (12:00 by default), in UTC */
    protected function tashkent(int $daysAgo = 1, string $time = '12:00:00'): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Tashkent')->subDays($daysAgo)->setTimeFromTimeString($time)->utc();
    }

    protected function tashkentDate(int $daysAgo = 1): string
    {
        return CarbonImmutable::now('Asia/Tashkent')->subDays($daysAgo)->toDateString();
    }

    /**
     * A row of the send journal as the gateway leaves it once the OFD accepted the receipt.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function journal(OfdTerminal $terminal, array $attributes = []): OfdMarketplaceReceipt
    {
        static $seq = 1000;

        return OfdMarketplaceReceipt::create($attributes + [
            'store_id' => $this->store->id,
            'fiscal_receipt_uuid' => (string) Str::uuid(),
            'terminal_id' => $terminal->terminal_id,
            'receipt_seq' => ++$seq,
            'receipt_time' => $this->tashkent(),
            'kind' => 0,
            'is_refund' => false,
            'cash' => 0,
            'card' => 100_000_00,
            'vat' => 10_714_29,
            'request_json' => '{}',
            'status' => OfdMarketplaceReceipt::ACCEPTED,
        ]);
    }

    /** @return list<string> the URLs asked since the fake was installed */
    protected function askedUrls(): array
    {
        return \Illuminate\Support\Facades\Http::recorded()->map(fn (array $pair) => $pair[0]->method() . ' ' . $pair[0]->url())->values()->all();
    }
}

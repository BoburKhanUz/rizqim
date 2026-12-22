<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Domain\Fiscal\Ofd\OfdTerminals;
use App\Models\OfdTerminal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Wave F step A: the owner's steps with a VFM certificate, rehearsed with a throw-away authority: ofd:csr (key and
 * request), ofd:cert:install (the certificate the OFD sent back), ofd:cert:activate (rotation). The private key
 * stays a 0600 file in the key directory: never printed, never in the database.
 */
class OfdTerminalCommandsTest extends TestCase
{
    use RefreshDatabase;
    use OfdCoreFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOfd();
    }

    /** @return array{0: int, 1: string} */
    private function run_(string $command, array $parameters = []): array
    {
        $code = Artisan::call($command, $parameters);

        return [$code, Artisan::output()];
    }

    /** The CSR in $output, answered as the OFD would: the same key, CN = the VFM number */
    private function issueFor(string $output, string $terminalId, string $keyName, int $days = 365): string
    {
        $this->assertSame(1, preg_match('/-----BEGIN CERTIFICATE REQUEST-----.+-----END CERTIFICATE REQUEST-----/s', $output, $match));
        $this->assertNotFalse(openssl_csr_get_subject($match[0]));
        $key = openssl_pkey_get_private((string) file_get_contents("{$this->ofdKeyDir}/{$keyName}.key"));
        $path = "{$this->ofdKeyDir}/{$terminalId}.crt";
        file_put_contents($path, $this->ofdSign(openssl_csr_new(['commonName' => $terminalId, 'UID' => 'rizqim-marketplace-1'], $key, ['digest_alg' => 'sha256']), $days));

        return $path;
    }

    public function test_csr_writes_a_private_key_file_and_prints_only_the_request(): void
    {
        [$code, $output] = $this->run_('ofd:csr', ['--cn' => 'RIZQIM MCHJ', '--uid' => 'rizqim-marketplace-1']);

        $this->assertSame(0, $code, $output);
        $path = "{$this->ofdKeyDir}/rizqim-marketplace-1.key";
        $this->assertFileExists($path);
        $this->assertSame('0600', substr(sprintf('%o', fileperms($path)), -4));
        $key = openssl_pkey_get_private((string) file_get_contents($path));
        $this->assertNotFalse($key, 'the key is not encrypted');
        $this->assertSame([2048, OPENSSL_KEYTYPE_RSA], [openssl_pkey_get_details($key)['bits'], openssl_pkey_get_details($key)['type']]);

        // PKCS#10 PEM with CN and UID, made with that key
        preg_match('/-----BEGIN CERTIFICATE REQUEST-----.+-----END CERTIFICATE REQUEST-----/s', $output, $match);
        $this->assertSame(['CN' => 'RIZQIM MCHJ', 'UID' => 'rizqim-marketplace-1'], openssl_csr_get_subject($match[0]));
        $this->assertSame(openssl_pkey_get_details($key)['key'], openssl_pkey_get_details(openssl_csr_get_public_key($match[0]))['key']);
        $this->assertStringNotContainsString('PRIVATE KEY', $output);

        // Never overwritten
        $before = file_get_contents($path);
        [$code, $output] = $this->run_('ofd:csr', ['--cn' => 'RIZQIM MCHJ', '--uid' => 'rizqim-marketplace-1']);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('allaqachon bor', $output);
        $this->assertSame($before, file_get_contents($path));

        foreach ([['--cn' => '', '--uid' => 'x'], ['--cn' => 'RIZQIM', '--uid' => 'x', '--name' => '../escape']] as $bad) {
            $this->assertSame(1, $this->run_('ofd:csr', $bad)[0]);
        }
        $this->assertSame(["{$this->ofdKeyDir}/rizqim-marketplace-1.key"], glob("{$this->ofdKeyDir}/*.key"));
        $this->assertSame(0, OfdTerminal::count());
    }

    public function test_install_stores_the_certificate_as_standby_and_activate_switches_to_it(): void
    {
        // A date before the moment the suite runs at: the certificates are valid from long ago, not from the real now
        $this->travelTo('2026-12-15 06:00:00');
        [, $csr] = $this->run_('ofd:csr', ['--cn' => 'RIZQIM MCHJ', '--uid' => 'rizqim-marketplace-1', '--name' => 'vfm-2026']);
        $certificate = $this->issueFor($csr, 'EZ000000000233', 'vfm-2026');

        // The key is found by itself among the key directory's files
        $this->ofdCertificate('ZZ000000000000', 'unrelated');
        [$code, $output] = $this->run_('ofd:cert:install', ['file' => $certificate, '--ofd-env' => 'test']);
        $this->assertSame(0, $code, $output);

        $terminal = OfdTerminal::sole();
        $this->assertSame(['test', 'EZ000000000233', 'vfm-2026', 'standby', 0], [$terminal->environment, $terminal->terminal_id, $terminal->key_name, $terminal->status, $terminal->last_receipt_seq]);
        $this->assertSame(64, strlen($terminal->fingerprint));
        $this->assertSame('2020-01-01 00:00:00', $terminal->not_before->toDateTimeString());
        // openssl counts the 365 days from the real clock
        $this->assertEqualsWithDelta(time() + 365 * 86400, $terminal->not_after->getTimestamp(), 120);
        $this->assertStringContainsString('BEGIN CERTIFICATE', $terminal->certificate_pem);
        // The database never holds the key
        $this->assertStringNotContainsString('PRIVATE KEY', json_encode($terminal->getAttributes()));
        $this->assertNull(app(OfdTerminals::class)->active('test'));
        $this->assertFalse(app(OfdTerminals::class)->ready());

        // Twice: refused
        [$code, $output] = $this->run_('ofd:cert:install', ['file' => $certificate, '--ofd-env' => 'test']);
        $this->assertSame([1, 1], [$code, OfdTerminal::count()]);
        $this->assertStringContainsString("allaqachon o'rnatilgan", $output);

        [$code, $output] = $this->run_('ofd:cert:activate', ['terminal_id' => 'EZ000000000233']);
        $this->assertSame(0, $code, $output);
        $this->assertSame('active', $terminal->fresh()->status);
        $this->assertSame('EZ000000000233', app(OfdTerminals::class)->active('test')?->terminal_id);
        // The configured environment is the emulator: nothing is active there
        $this->assertNull(app(OfdTerminals::class)->active());

        // Rotation: the next certificate retires this one and starts at 0 (the first receipt is number 1)
        $terminal->fresh()->forceFill(['last_receipt_seq' => 4711])->save();
        [, $csr] = $this->run_('ofd:csr', ['--cn' => 'RIZQIM MCHJ', '--uid' => 'rizqim-marketplace-1', '--name' => 'vfm-2027']);
        $this->assertSame(0, $this->run_('ofd:cert:install', ['file' => $this->issueFor($csr, 'EZ000000000999', 'vfm-2027'), '--ofd-env' => 'test', '--key' => 'vfm-2027'])[0]);
        [$code, $output] = $this->run_('ofd:cert:activate', ['terminal_id' => 'EZ000000000999']);
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('EZ000000000233', $output);
        $this->assertSame([['EZ000000000233', 'retired', 4711], ['EZ000000000999', 'active', 0]],
            OfdTerminal::orderBy('id')->get()->map(fn (OfdTerminal $row) => [$row->terminal_id, $row->status, $row->last_receipt_seq])->all());
        $this->assertNotNull(OfdTerminal::where('terminal_id', 'EZ000000000233')->value('retired_at'));

        // A retired VFM never comes back; activating the active one again changes nothing
        $this->assertSame(1, $this->run_('ofd:cert:activate', ['terminal_id' => 'EZ000000000233'])[0]);
        $this->assertSame(0, $this->run_('ofd:cert:activate', ['terminal_id' => 'EZ000000000999'])[0]);
        $this->assertSame(1, $this->run_('ofd:cert:activate', ['terminal_id' => 'NOPE'])[0]);
        $this->assertSame(1, OfdTerminal::where('status', 'active')->count());
    }

    public function test_a_certificate_that_is_not_ours_or_not_usable_is_refused(): void
    {
        [, $csr] = $this->run_('ofd:csr', ['--cn' => 'RIZQIM MCHJ', '--uid' => 'u1', '--name' => 'mine']);
        $mine = $this->issueFor($csr, 'EZ000000000233', 'mine');

        // A certificate for a key that is not in the key directory
        $foreign = "{$this->ofdKeyDir}/foreign.crt";
        file_put_contents($foreign, $this->ofdCertificate('EZ000000000777', 'gone'));
        unlink("{$this->ofdKeyDir}/gone.key");
        [$code, $output] = $this->run_('ofd:cert:install', ['file' => $foreign, '--ofd-env' => 'test']);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('mos kalit topilmadi', $output);

        // The wrong key named, an unknown environment, not a certificate, no such file
        $this->ofdCertificate('ZZ000000000000', 'other');
        foreach ([
            ['file' => $mine, '--ofd-env' => 'test', '--key' => 'other'],
            ['file' => $mine, '--ofd-env' => 'staging'],
            ['file' => "{$this->ofdKeyDir}/mine.key", '--ofd-env' => 'test'],
            ['file' => "{$this->ofdKeyDir}/absent.crt", '--ofd-env' => 'test'],
        ] as $parameters) {
            [$code, $output] = $this->run_('ofd:cert:install', $parameters);
            $this->assertSame(1, $code, $output);
            $this->assertStringNotContainsString('PRIVATE KEY', $output);
        }
        $this->assertSame(0, OfdTerminal::count());

        // An expired certificate can be stored (it says what it is) but never activated
        [, $csr] = $this->run_('ofd:csr', ['--cn' => 'RIZQIM MCHJ', '--uid' => 'u2', '--name' => 'old']);
        $this->assertSame(0, $this->run_('ofd:cert:install', ['file' => $this->issueFor($csr, 'EZ000000000001', 'old', 1)])[0]);
        $this->travel(3)->days();
        [$code, $output] = $this->run_('ofd:cert:activate', ['terminal_id' => 'EZ000000000001']);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('amal qilmaydi', $output);
        $this->assertSame('standby', OfdTerminal::sole()->status);

        // The key file went missing after the install: not activated either
        $this->travelBack();
        $this->assertSame(0, $this->run_('ofd:cert:install', ['file' => $mine, '--ofd-env' => 'emulator'])[0]);
        rename("{$this->ofdKeyDir}/mine.key", "{$this->ofdKeyDir}/mine.bak");
        $this->assertSame(1, $this->run_('ofd:cert:activate', ['terminal_id' => 'EZ000000000233'])[0]);
        $this->assertSame(0, OfdTerminal::where('status', 'active')->count());
    }

    public function test_numbers_are_handed_out_one_by_one_and_stop_at_the_maximum(): void
    {
        $terminal = $this->ofdTerminal();
        $terminals = app(OfdTerminals::class);
        // A new receipt each time: one receipt holds at most one open number
        $next = fn () => (new \App\Models\FiscalReceipt())->forceFill(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'store_id' => 1]);
        $receipt = $next();
        $row = fn (int $seq) => ['request_json' => "{\"ReceiptSeq\":{$seq}}", 'receipt_time' => now()];

        $this->assertSame([1, 2, 3], array_map(fn () => $terminals->allocate($terminal, $next(), $row)->receipt_seq, [1, 2, 3]));
        $this->assertSame(3, $terminal->fresh()->last_receipt_seq);

        // A row that cannot be built takes no number
        try {
            $terminals->allocate($terminal, $receipt, fn () => throw new \RuntimeException('cannot map'));
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertSame('cannot map', $e->getMessage());
        }
        $this->assertSame(3, $terminal->fresh()->last_receipt_seq);

        // 999 999 999 999 is the last number of a VFM
        $terminal->forceFill(['last_receipt_seq' => 999_999_999_998])->save();
        $this->assertSame(999_999_999_999, $terminals->allocate($terminal, $next(), $row)->receipt_seq);
        try {
            $terminals->allocate($terminal, $next(), $row);
            $this->fail('past the maximum a new certificate is needed');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('yangi sertifikat kerak', $e->getMessage());
        }

        // A retired terminal hands out nothing
        $terminal->forceFill(['status' => 'retired', 'last_receipt_seq' => 5])->save();
        try {
            $terminals->allocate($terminal, $receipt, $row);
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('faol emas', $e->getMessage());
        }
        $this->assertSame(5, $terminal->fresh()->last_receipt_seq);
    }

    /** Review S5: a certificate of the emulator's own authority is never a production VFM */
    public function test_a_certificate_of_the_emulator_is_refused_as_a_production_vfm(): void
    {
        $install = function (\Tests\Support\OfdTestPki $pki, string $environment, ?string $terminalId = null): array {
            $issued = $pki->issue($terminalId);
            $name = 'key-' . strtolower($issued['terminal_id']);
            file_put_contents("{$this->ofdKeyDir}/{$name}.key", $issued['key']);
            chmod("{$this->ofdKeyDir}/{$name}.key", 0600);
            file_put_contents("{$this->ofdKeyDir}/{$name}.crt", $issued['certificate']);

            return $this->run_('ofd:cert:install', ['file' => "{$this->ofdKeyDir}/{$name}.crt", '--ofd-env' => $environment, '--key' => $name]);
        };

        // By its issuer (whatever the VFM number looks like) ...
        foreach ([null, 'EZ000000000555'] as $terminalId) {
            [$code, $output] = $install(\Tests\Support\OfdTestPki::make(), 'production', $terminalId);
            $this->assertSame(1, $code, $output);
            $this->assertStringContainsString('emulyatori bergan', $output);
        }
        // ... and by the emulator's VFM numbers (whoever signed it)
        [$code, $output] = $install(\Tests\Support\OfdTestPki::standIn(), 'production', 'EM000000000556');
        $this->assertSame(1, $code, $output);
        $this->assertSame(0, OfdTerminal::count());

        // Where it belongs it is installed; a certificate of another authority may be a production VFM
        $this->assertSame(0, $install(\Tests\Support\OfdTestPki::make(), 'emulator')[0]);
        $this->assertSame(0, $install(\Tests\Support\OfdTestPki::make(), 'test')[0]);
        $this->assertSame(0, $install(\Tests\Support\OfdTestPki::standIn(), 'production')[0]);
        $this->assertSame(['emulator', 'test', 'production'], OfdTerminal::orderBy('id')->pluck('environment')->all());
        $this->assertStringStartsWith('EZ', OfdTerminal::where('environment', 'production')->value('terminal_id'));
    }

    /** Review S3: the rotation says how many receipts still hold a number of the old VFM */
    public function test_activate_warns_about_the_receipts_still_open_on_the_old_terminal(): void
    {
        $old = $this->ofdTerminal('EZ000000000001');
        foreach ([['allocated', false], ['allocated', true], ['allocated', true], ['accepted', false], ['rejected', false]] as $index => [$status, $uncertain]) {
            \App\Models\OfdMarketplaceReceipt::create([
                'store_id' => 1, 'fiscal_receipt_uuid' => (string) \Illuminate\Support\Str::uuid(), 'terminal_id' => $old->terminal_id, 'receipt_seq' => $index + 1,
                'receipt_time' => now(), 'request_json' => '{}', 'status' => $status, 'uncertain' => $uncertain,
            ]);
        }
        $this->assertSame(['open' => 3, 'uncertain' => 2], app(OfdTerminals::class)->openReceipts($old));

        $terminals = app(OfdTerminals::class);
        $terminals->install($this->ofdCertificate('EZ000000000002', 'new'), 'emulator', 'new');
        [$code, $output] = $this->run_('ofd:cert:activate', ['terminal_id' => 'EZ000000000002']);

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('qabul qilinmagan cheklar: 3 ta', $output);
        $this->assertStringContainsString("ro'yxatdan o'tgan bo'lishi mumkin): 2 ta", $output);
        $this->assertStringContainsString("kalit faylini o'chirmang", $output);

        // Nothing open: no such warning
        $terminals->install($this->ofdCertificate('EZ000000000003', 'newer'), 'emulator', 'newer');
        [, $output] = $this->run_('ofd:cert:activate', ['terminal_id' => 'EZ000000000003']);
        $this->assertStringNotContainsString('qabul qilinmagan', $output);
    }
}

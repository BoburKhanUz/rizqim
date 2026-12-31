<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * PHP's JIT is off wherever this code runs. The function JIT of PHP 8.0-8.3 compiles a method as a closure when it gets
 * hot through a first-class callable (`CoveredOrders::without(...)`), and the later plain calls then end the process with
 * SIGSEGV (https://github.com/php/php-src/issues/26124, not planned for 8.3). setup-php switches that JIT on in CI
 * (opcache.jit=1235), so a server started there has to switch it off itself: two e2e jobs lost their server this way.
 */
class JitIsOffTest extends TestCase
{
    private const INI_VALUES = 'opcache.jit=off, opcache.jit_buffer_size=0';

    /** @return array<string, array{0: string}> */
    public static function iniFiles(): array
    {
        return [
            'production' => ['backend/docker/php.ini'],
            'the e2e servers' => ['scripts/php-no-jit/no-jit.ini'],
            'the load test kit' => ['scripts/scale-test/php/zz-scale-opcache.ini'],
        ];
    }

    #[DataProvider('iniFiles')]
    public function test_the_ini_file_leaves_no_way_to_turn_the_jit_on(string $file): void
    {
        $ini = parse_ini_file($this->root($file), false, INI_SCANNER_RAW);

        $this->assertIsArray($ini);
        $this->assertSame('off', $ini['opcache.jit'] ?? null, $file);
        $this->assertSame('0', $ini['opcache.jit_buffer_size'] ?? null, $file);
    }

    public function test_every_ci_job_installs_php_with_the_jit_off(): void
    {
        $steps = 0;
        foreach (glob($this->root('.github/workflows/*.yml')) ?: [] as $workflow) {
            // One element per step: from its "- " to the next one of the same list
            foreach (preg_split('/^ {6}- /m', (string) file_get_contents($workflow)) ?: [] as $step) {
                if (str_starts_with($step, 'uses: shivammathur/setup-php@') || str_contains($step, "\n        uses: shivammathur/setup-php@")) {
                    $steps++;
                    $this->assertStringContainsString('ini-values: '.self::INI_VALUES."\n", $step, basename($workflow));
                }
            }
        }

        $this->assertGreaterThan(0, $steps);
        $this->assertSame($steps, array_sum(array_map(
            fn (string $workflow) => preg_match_all('/^[^#\n]*uses: shivammathur\/setup-php@/m', (string) file_get_contents($workflow)),
            glob($this->root('.github/workflows/*.yml')) ?: [],
        )), 'a setup-php step this test did not read');
    }

    public function test_every_script_that_starts_the_server_has_the_jit_off(): void
    {
        $servers = [];
        foreach ($this->shellScripts() as $script) {
            $text = (string) file_get_contents($script);
            $code = (string) preg_replace('/^\s*#.*$/m', '', $text);
            $name = substr($script, strlen($this->root('')));

            if (preg_match('/\bphp artisan serve\b/', $code) === 1) {
                $servers[] = $name;
                // artisan serve starts a php of its own, which reads ini files and the environment, never this one's -d.
                // The load test kit has an ini directory of its own (iniFiles)
                if ($name !== 'scripts/scale-test/server.sh') {
                    $this->assertTrue(
                        preg_match('/^\s*PHP_INI_SCAN_DIR="\$\{PHP_INI_SCAN_DIR:-\}:.*scripts\/php-no-jit/m', $code) === 1,
                        "$name starts `php artisan serve` without scripts/php-no-jit in PHP_INI_SCAN_DIR",
                    );
                }
            }
            foreach (preg_split('/\n/', $code) ?: [] as $line) {
                if (preg_match('/\bphp\b.* -S /', $line) === 1) {
                    $servers[] = $name;
                    $this->assertStringContainsString('-d opcache.jit=off', $line, $name);
                }
            }
        }

        foreach (['scripts/pos-e2e.sh', 'scripts/e2e-stack.sh', 'customer/mobile/scripts/check-server.sh', 'scripts/partner-e2e.sh', 'partner/mobile/tool/server-check.sh', 'courier/tool/server-check.sh'] as $known) {
            $this->assertContains($known, $servers, 'the scan no longer finds this script');
        }
    }

    public function test_the_e2e_ini_directory_wins_over_an_ini_that_turns_the_jit_on(): void
    {
        $dir = sys_get_temp_dir().'/jit-'.bin2hex(random_bytes(6));
        mkdir($dir);
        file_put_contents("$dir/99-pecl.ini", "opcache.enable=1\nopcache.jit_buffer_size=256M\nopcache.jit=1235\n");

        try {
            $php = new Process(
                [PHP_BINARY, '-r', 'echo extension_loaded("Zend OPcache") ? ini_get("opcache.jit_buffer_size") : "none";'],
                null,
                ['PHP_INI_SCAN_DIR' => ":$dir:".$this->root('scripts/php-no-jit')],
            );
            $php->mustRun();
        } finally {
            unlink("$dir/99-pecl.ini");
            rmdir($dir);
        }

        if ($php->getOutput() === 'none') {
            $this->markTestSkipped('this PHP has no OPcache');
        }
        $this->assertSame('0', $php->getOutput());
    }

    private function root(string $path): string
    {
        return dirname(base_path()).'/'.$path;
    }

    /** @return list<string> */
    private function shellScripts(): array
    {
        $found = [];
        foreach (['scripts', 'courier/tool', 'partner/mobile/tool', 'customer/mobile/scripts', 'infra'] as $dir) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root($dir), \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if ($file instanceof \SplFileInfo && $file->getExtension() === 'sh') {
                    $found[] = $file->getPathname();
                }
            }
        }

        return $found;
    }
}

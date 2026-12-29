<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Phase 9, C2-R: the customer app asks from https://localhost, so its browser sends an OPTIONS before the first call of
 * every address. nginx answers those itself (backend/docker/nginx.conf, the origins rendered by pools.sh from
 * CORS_ALLOWED_ORIGINS): a start of the app takes no php-fpm worker of the pool where orders are placed. What it says must
 * be what Laravel (config/cors.php) would have said, for the same origins and paths and no others.
 */
class CorsPreflightAtNginxTest extends TestCase
{
    /** @return array<string, string> origin as the browser sends it => what nginx answers with */
    private function rendered(string $origins): array
    {
        $dir = storage_path('framework/testing/preflight-' . Str::random(8));
        File::ensureDirectoryExists($dir);
        try {
            (new Process(['sh', base_path('docker/pools.sh'), 'render', $dir], null, ['CORS_ALLOWED_ORIGINS' => $origins]))->mustRun();
            $conf = File::get("{$dir}/rizqim-pools-http.conf");
        } finally {
            File::deleteDirectory($dir);
        }
        $this->assertSame(1, preg_match('/^map \$http_origin \$rizqim_cors_origin \{\n(.*?)^\}/ms', $conf, $map), $conf);
        $this->assertStringContainsString('default "";', $map[1]);
        preg_match_all('/^\s*"([^"]+)" "([^"]+)";$/m', $map[1], $pairs);

        return array_combine($pairs[1], $pairs[2]);
    }

    public function test_the_origins_are_those_of_the_servers_own_list(): void
    {
        $this->assertSame(
            ['https://localhost' => 'https://localhost', 'https://panel.example.uz' => 'https://panel.example.uz'],
            $this->rendered(' https://panel.example.uz/ ,https://localhost,,HTTPS://LOCALHOST'),
        );
    }

    public function test_what_nginx_cannot_be_sure_of_is_left_to_laravel(): void
    {
        // Empty: Laravel takes the addresses of TELEGRAM_WEBAPP_URL and APP_URL. "*": Laravel answers "*", not the origin
        $this->assertSame([], $this->rendered(''));
        $this->assertSame([], $this->rendered('https://localhost,*'));
        // Nothing of the variable gets into nginx's own language
        $this->assertSame(['https://localhost' => 'https://localhost'], $this->rendered('https://a.uz"; } server {,https://$host,https://localhost'));
    }

    public function test_nginx_says_what_laravel_says(): void
    {
        config(['cors.allowed_origins' => ['https://panel.example.uz', 'https://localhost']]);
        $asked = ['Origin' => 'https://localhost', 'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'authorization,content-type,idempotency-key'];
        $laravel = $this->withHeaders($asked)->options('/api/v1/orders');
        $laravel->assertNoContent();
        $expected = collect($laravel->headers->all())->filter(fn ($value, $name) => str_starts_with($name, 'access-control-'))
            ->map(fn (array $value) => $value[0])->sortKeys()->all();
        $this->assertCount(4, $expected);

        $conf = File::get(base_path('docker/nginx.conf'));
        $this->assertSame(1, preg_match('/^    location = \/rizqim-preflight \{\n(.*?)^    \}/ms', $conf, $location));
        $this->assertStringContainsString('internal;', $location[1]);
        $this->assertStringContainsString('return 204;', $location[1]);
        preg_match_all('/^\s*add_header (Access-Control-\S+) (.+);$/m', $location[1], $headers);
        $nginx = collect(array_combine($headers[1], $headers[2]))->mapWithKeys(fn (string $value, string $name) => [strtolower($name) => strtr($value, [
            '$rizqim_preflight' => $asked['Origin'],
            '$http_access_control_request_method' => $asked['Access-Control-Request-Method'],
            '$http_access_control_request_headers' => $asked['Access-Control-Request-Headers'],
        ])])->sortKeys()->all();
        $this->assertSame($expected, $nginx);
    }

    public function test_only_a_preflight_of_the_api_is_taken_from_laravel(): void
    {
        // The paths Laravel's CORS covers; sanctum/csrf-cookie (no cross-origin caller) stays with it
        $this->assertSame(['api/*', 'sanctum/csrf-cookie'], config('cors.paths'));
        $conf = File::get(base_path('docker/nginx.conf'));
        $this->assertSame(1, preg_match('/^map "\$request_method:\$http_access_control_request_method:\$uri" \$rizqim_preflight \{\n(.*?)^\}/ms', $conf, $map));
        $this->assertSame(1, preg_match('/^\s*"~(\S+)"\s+\$rizqim_cors_origin;$/m', $map[1], $rule));
        $asks = fn (string $request): int => preg_match('#' . $rule[1] . '#', $request);
        $this->assertSame(1, $asks('OPTIONS:POST:/api/v1/orders'));
        foreach (['OPTIONS::/api/v1/orders', 'GET:POST:/api/v1/orders', 'POST:POST:/api/v1/orders', 'OPTIONS:GET:/sanctum/csrf-cookie', 'OPTIONS:GET:/x/api/v1'] as $other) {
            $this->assertSame(0, $asks($other), $other);
        }
    }
}

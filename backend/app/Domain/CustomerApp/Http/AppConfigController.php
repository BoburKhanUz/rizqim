<?php

namespace App\Domain\CustomerApp\Http;

use App\Domain\CustomerApp\CustomerAppServiceProvider;
use App\Http\Controllers\Controller;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

#[Group('Customer app', 'Mijoz mobil ilovasi: sozlama, kirishning qo\'shimcha qadamlari, raqamni almashtirish.')]
class AppConfigController extends Controller
{
    /** The app's own version, sent with every request of the app */
    public const VERSION_HEADER = 'X-Rizqim-App-Version';

    /**
     * App configuration
     *
     * The customer app's first request: no token, answered whether the app is switched on or not. `enabled`: sign-in
     * through the app is open. `release.state` is `outdated` when the `X-Rizqim-App-Version` header is a version
     * (`1.4.0`) below `release.min_version` (the app then takes no new order and offers `release.url`), else `ok`:
     * also without the header or with one that is no version. `links`: the pages the app opens.
     *
     * @unauthenticated
     *
     * @response array{success: true, message: string, data: array{enabled: bool, release: array{state: 'ok'|'outdated', min_version: string, latest: string, url: string}, links: array{terms: string, privacy: string, delete_account: string, support: string}}}
     */
    #[HeaderParameter('X-Rizqim-App-Version', 'The app\'s version, MAJOR.MINOR.PATCH', required: false, type: 'string', example: '1.4.0')]
    public function show(Request $request): JsonResponse
    {
        $minimum = (string) config('customer_app.release.min_version');

        return response()->json([
            'success' => true,
            'message' => '',
            'data' => [
                'enabled' => CustomerAppServiceProvider::enabled(),
                'release' => [
                    'state' => self::outdated($request->header(self::VERSION_HEADER), $minimum) ? 'outdated' : 'ok',
                    'min_version' => $minimum,
                    'latest' => (string) config('customer_app.release.latest'),
                    'url' => (string) config('customer_app.release.url'),
                ],
                'links' => CustomerAppServiceProvider::links(),
            ],
        ]);
    }

    /**
     * Only a well-formed version below a well-formed minimum: a header nobody can read, or a mistyped minimum in the
     * environment, locks no one out.
     */
    public static function outdated(mixed $version, string $minimum): bool
    {
        $have = self::parse($version);
        $need = self::parse($minimum);

        return $have !== null && $need !== null && ($have <=> $need) < 0;
    }

    /**
     * MAJOR.MINOR.PATCH, with or without a pre-release / build suffix (`-rc.1`, `+42`); the three numbers decide.
     *
     * @return array{0: int, 1: int, 2: int}|null
     */
    private static function parse(mixed $version): ?array
    {
        if (!is_string($version) || !preg_match('/\A(\d{1,9})\.(\d{1,9})\.(\d{1,9})(?:[-+][0-9A-Za-z.+-]{1,64})?\z/', $version, $m)) {
            return null;
        }

        return [(int) $m[1], (int) $m[2], (int) $m[3]];
    }
}

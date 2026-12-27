<?php

namespace App\OpenApi;

use App\Http\Middleware\EnsureIdempotency;
use App\Http\Middleware\RequireIdempotencyKey;
use Dedoc\Scramble\Contracts\OperationTransformer;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Routing\Route;

/**
 * P3-26: every route behind EnsureIdempotency documents the `Idempotency-Key` header, so the generated TypeScript and
 * Dart clients expose it. Required on the POS routes (an EnsureIdempotency scope starting with `pos.`: the controllers
 * refuse such a change without a key) unless the middleware says `optional` (EnsureIdempotency:pos.x,optional),
 * optional elsewhere (honoured when sent). A header the controller documented
 * itself (HeaderParameter) is replaced, so each operation has it once and with the same text.
 *
 * Phase 7 (K0): a route behind `idempotency.required` (RequireIdempotencyKey: 400 without the header) documents it
 * required, whatever its scope.
 */
class IdempotencyKeyHeader implements OperationTransformer
{
    public const HEADER = 'Idempotency-Key';

    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        if (self::scopeOf($routeInfo->route) === false) {
            return;
        }
        $required = self::requires($routeInfo->route);

        $operation->parameters = array_values(array_filter(
            $operation->parameters,
            fn ($parameter) => !($parameter instanceof Parameter && $parameter->in === 'header' && strcasecmp($parameter->name, self::HEADER) === 0),
        ));

        $header = new Parameter(self::HEADER, 'header');
        $header->required = $required;
        $header->description = $required
            ? 'Required: a new UUID per action, the same one when retrying it (428 or 400 without).'
            : 'Optional: a new UUID per action, the same one when retrying it; a repeat returns the first answer.';
        $header->setSchema(Schema::fromType(new StringType));
        $operation->addParameters([$header]);
    }

    /**
     * Whether the route refuses a change without the header: a POS scope (`pos.`) not marked `optional`, or the
     * `idempotency.required` middleware.
     */
    public static function requires(Route $route): bool
    {
        if (self::middlewareScope($route, [RequireIdempotencyKey::class, RequireIdempotencyKey::ALIAS]) !== false) {
            return true;
        }
        $scope = self::middlewareScope($route, [EnsureIdempotency::class]);
        if ($scope === false) {
            return false;
        }
        [$scope, $mode] = array_pad(explode(',', (string) $scope, 2), 2, null);

        return str_starts_with((string) $scope, 'pos.') && $mode !== 'optional';
    }

    /**
     * The scope of the route's Idempotency-Key middleware (EnsureIdempotency or `idempotency.required`; null: the
     * middleware without one), or false when it has none.
     */
    public static function scopeOf(Route $route): string|false|null
    {
        return self::middlewareScope($route, [RequireIdempotencyKey::class, RequireIdempotencyKey::ALIAS, EnsureIdempotency::class]);
    }

    /**
     * @param  list<string>  $names  middleware class names or aliases
     */
    private static function middlewareScope(Route $route, array $names): string|false|null
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (!is_string($middleware)) {
                continue;
            }
            foreach ($names as $name) {
                if ($middleware === $name) {
                    return null;
                }
                if (str_starts_with($middleware, $name . ':')) {
                    return substr($middleware, strlen($name) + 1);
                }
            }
        }

        return false;
    }
}

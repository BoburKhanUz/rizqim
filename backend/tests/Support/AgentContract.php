<?php

namespace Tests\Support;

use App\Domain\Agents\Enums\AgentReason;
use App\Domain\Agents\Http\AdminAgentShapes as Office;
use App\Domain\Agents\Http\AgentShapes as App;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprTrueNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayShapeNode;
use PHPStan\PhpDocParser\Ast\Type\ConstTypeNode;
use PHPStan\PhpDocParser\Ast\Type\GenericTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Ast\Type\TypeNode;
use PHPStan\PhpDocParser\Ast\Type\UnionTypeNode;
use PHPStan\PhpDocParser\Lexer\Lexer;
use PHPStan\PhpDocParser\Parser\ConstExprParser;
use PHPStan\PhpDocParser\Parser\TokenIterator;
use PHPStan\PhpDocParser\Parser\TypeParser;
use PHPStan\PhpDocParser\ParserConfig;
use PHPUnit\Framework\Assert;

/**
 * The frozen contract of the field agents' app and of their part of the control centre: one shape per answer (AgentShapes,
 * AdminAgentShapes) and the examples of packages/api-spec/fixtures/agents that the clients are built against. An answer built by
 * the server is held to its shape: `AgentContract::assertAnswers('agents.me', $response)`, one call per fixture a route can
 * produce. Stricter than CourierContract: null only where the shape says so, an enum's own words, exactly the shape's keys.
 */
final class AgentContract
{
    /** What `data` of a fixture's answer is, by the fixture's name up to its variant */
    public const SHAPES = [
        'agents.session' => App::SESSION,
        'agents.me' => App::ME,
        'agents.today' => App::TODAY,
        'agents.places' => App::PLACES,
        'agents.place' => App::PLACE,
        'agents.similar' => App::SIMILAR,
        'agents.update' => App::PLACE,
        'agents.photo' => App::PLACE,
        'agents.consent_send' => App::CONSENT_SENT,
        'agents.consent' => App::PLACE,
        'agents.submit' => App::PLACE,
        'agents.give_up' => App::PLACE,
        'agents.contacted' => App::PLACE,
        'agents.pos_wanted' => App::PLACE,
        'agents.checks' => App::CHECKS,
        'agents.test_order' => App::TEST,
        'agents.open' => App::PLACE,
        'agents.pay' => App::PAY,
        'agents.pay_dispute' => App::DISPUTE,
        'admin.agents' => Office::AGENTS,
        'admin.agents_invited' => Office::INVITED,
        'admin.agents_invited_again' => Office::INVITED,
        'admin.agents_blocked' => Office::AGENT,
        'admin.agents_unblocked' => Office::INVITED,
        'admin.agents_moved' => Office::MOVED,
        'admin.agent_places' => Office::QUEUE,
        'admin.agent_place' => Office::REVIEW,
        'admin.agent_place_approved' => Office::APPROVED,
        'admin.agent_place_returned' => Office::RETURNED,
        'admin.application_given' => Office::APPLICATION_AGENT,
        'admin.agent_pay' => Office::PAY,
        'admin.agent_pay_list' => Office::PAY_LIST,
        'admin.agent_pay_list_created' => Office::PAY_LIST,
        'admin.agent_pay_list_approved' => Office::PAY_LIST,
        'admin.agent_pay_list_rejected' => Office::PAY_LIST,
        'admin.agent_pay_list_paid' => Office::PAY_LIST,
        'admin.agent_month' => Office::AGENT_PAY,
        'admin.agent_contract_added' => Office::CONTRACTS,
        'admin.agent_contract_changed' => Office::CONTRACTS,
        'admin.agent_corrected' => Office::CORRECTED,
        'admin.agent_disputes' => Office::DISPUTES,
        'admin.agent_dispute_answered' => Office::DISPUTE,
    ];

    /** The whole refusal where its `data` holds more than the reason */
    private const REFUSALS = [
        'agents.update.409.version_changed' => App::ERROR_VERSION,
        'agents.submit.422.incomplete' => App::ERROR_INCOMPLETE,
        'agents.open.422.checks_missing' => App::ERROR_CHECKS,
        'agents.consent_send.429.too_many_codes' => App::ERROR_WAIT,
        'admin.agent_place_approved.409.duplicate' => Office::ERROR_DUPLICATE,
        'admin.agent_pay_list_created.409.list_exists' => Office::ERROR_LIST,
    ];

    public static function dir(): string
    {
        return dirname(base_path()) . '/packages/api-spec/fixtures/agents';
    }

    /**
     * @return list<string> fixture names (file names without .json), sorted
     */
    public static function names(): array
    {
        $names = array_map(fn (string $path) => basename($path, '.json'), glob(self::dir() . '/*.json') ?: []);
        sort($names);

        return $names;
    }

    /**
     * @return array<string, mixed>
     */
    public static function fixture(string $name): array
    {
        $path = self::dir() . "/{$name}.json";
        Assert::assertFileExists($path, "No fixture of the agents [{$name}]");

        return json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    }

    /** The type of the whole answer (the envelope included) the fixture stands for. */
    public static function envelope(string $name): string
    {
        $parts = explode('.', $name);
        $status = count($parts) > 1 && ctype_digit($parts[count($parts) - 2]) ? (int) $parts[count($parts) - 2] : 200;
        if ($status >= 400) {
            return self::REFUSALS[$name] ?? ($parts[0] === 'admin' ? Office::ERROR : App::ERROR);
        }
        $base = implode('.', array_slice($parts, 0, 2));
        Assert::assertArrayHasKey($base, self::SHAPES, "Fixture [{$name}] has no shape in AgentContract::SHAPES");

        return 'array{success: true, message: string, data: ' . self::SHAPES[$base] . '}';
    }

    /**
     * The answer has the status of the fixture and the shape it stands for; a refusal its reason and sentence too.
     *
     * @param  \Illuminate\Testing\TestResponse<\Symfony\Component\HttpFoundation\Response>  $response
     */
    public static function assertAnswers(string $name, \Illuminate\Testing\TestResponse $response): void
    {
        $fixture = self::fixture($name);
        Assert::assertSame($fixture['status'], $response->getStatusCode(), "[{$name}] " . mb_substr((string) $response->getContent(), 0, 500));
        self::assertShape(self::envelope($name), $response->json(), $name);
        if ($fixture['status'] >= 400) {
            Assert::assertSame([$fixture['response']['data']['reason'], self::sentence($fixture['response']['message'])], [$response->json('data.reason'), self::sentence($response->json('message'))], $name);
        }
    }

    public static function assertShape(string $type, mixed $value, string $what = ''): void
    {
        $problem = self::problem(self::parse($type), $value, '$');
        Assert::assertNull($problem, trim("{$what}: {$problem}", ' :'));
    }

    /** The sentence of a refusal as AgentReason has it: list_exists says which days it is about, "1–15-fevral" */
    public static function sentence(mixed $message): string
    {
        return (string) preg_replace('/^(\d+–)?\d+-[a-z]+ uchun/u', 'Bu davr uchun', (string) $message);
    }

    /** A shape as the parser sees it; a type it cannot read fails here. */
    public static function parse(string $type): TypeNode
    {
        $config = new ParserConfig([]);
        $tokens = new TokenIterator((new Lexer($config))->tokenize($type));
        $node = (new TypeParser($config, new ConstExprParser($config)))->parse($tokens);
        Assert::assertTrue($tokens->isCurrentTokenType(Lexer::TOKEN_END), "The shape is not read to its end: {$type}");

        return $node;
    }

    private static function problem(TypeNode $type, mixed $value, string $path): ?string
    {
        $got = get_debug_type($value) . (is_scalar($value) ? ' ' . json_encode($value, JSON_UNESCAPED_UNICODE) : '');

        return match (true) {
            $type instanceof UnionTypeNode => self::ofUnion($type, $value, $path),
            $type instanceof ArrayShapeNode => self::ofShape($type, $value, $path, $got),
            $type instanceof GenericTypeNode && (string) $type->type === 'list' => self::ofList($type, $value, $path, $got),
            $type instanceof ConstTypeNode => $value === ($type->constExpr instanceof ConstExprTrueNode) ? null : "{$path}: expected {$type}, got {$got}",
            $type instanceof IdentifierTypeNode => self::ofName($type->name, $value, $path, $got),
            default => "{$path}: a type this contract does not know: {$type}",
        };
    }

    private static function ofUnion(UnionTypeNode $type, mixed $value, string $path): ?string
    {
        $problems = [];
        foreach ($type->types as $one) {
            $problem = self::problem($one, $value, $path);
            if ($problem === null) {
                return null;
            }
            $problems[] = $problem;
        }

        // The first way is the value, the last one `null`: that it is not null says nothing
        return $problems[0];
    }

    private static function ofShape(ArrayShapeNode $type, mixed $value, string $path, string $got): ?string
    {
        if (!is_array($value)) {
            return "{$path}: expected an object, got {$got}";
        }
        $known = [];
        foreach ($type->items as $item) {
            $key = trim((string) $item->keyName, "'\"");
            $known[] = $key;
            if (!array_key_exists($key, $value)) {
                if ($item->optional) {
                    continue;
                }

                return "{$path}: no key `{$key}`";
            }
            if (($problem = self::problem($item->valueType, $value[$key], "{$path}.{$key}")) !== null) {
                return $problem;
            }
        }
        $extra = array_diff(array_map(strval(...), array_keys($value)), $known);

        return $extra === [] ? null : "{$path}: keys no shape names: " . implode(', ', $extra);
    }

    private static function ofList(GenericTypeNode $type, mixed $value, string $path, string $got): ?string
    {
        if (!is_array($value) || !array_is_list($value)) {
            return "{$path}: expected a list, got {$got}";
        }
        foreach ($value as $i => $one) {
            if (($problem = self::problem($type->genericTypes[0], $one, "{$path}[{$i}]")) !== null) {
                return $problem;
            }
        }

        return null;
    }

    private static function ofName(string $name, mixed $value, string $path, string $got): ?string
    {
        $fits = match ($name) {
            'true' => $value === true,
            'false' => $value === false,
            'null' => $value === null,
            'int' => is_int($value),
            'float' => is_int($value) || is_float($value),
            'bool' => is_bool($value),
            'string' => is_string($value),
            default => enum_exists(ltrim($name, '\\')) && is_string($value) && ltrim($name, '\\')::tryFrom($value) !== null,
        };

        return $fits ? null : "{$path}: expected {$name}, got {$got}";
    }

    /** The words of a refusal, as the one list of them says */
    public static function reason(string $word): AgentReason
    {
        $reason = AgentReason::tryFrom($word);
        Assert::assertNotNull($reason, "No such reason: {$word}");

        return $reason;
    }
}

<?php

namespace App\Domain\Pos\Costing;

use App\Domain\Pos\Billing\PosActionException;
use App\Enums\IngredientKind;
use App\Enums\MenuUnit;
use App\Enums\RecipeSource;
use App\Enums\RecipeTarget;
use App\Enums\RecipeUnit;
use App\Models\Ingredient;
use App\Models\Recipe;
use App\Models\RecipeLine;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Quantity;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\Exception\MathException;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A1 (tannarx kartasi): recipes. A recipe is a chain of VERSIONS (one `recipes` row each) of one target: a dish, a
 * variant, a modifier or a prepared ingredient.
 *
 * - save(): closes the current version (valid_to = now) and inserts the next one (valid_from = now) in one
 *   transaction; a version is never edited, so a sale is always costed by the version that was in force when it was
 *   sold. A save identical to the current version writes nothing. Optimistic: the caller says which version it edited
 *   (`expected version`: the current version_no, 0 when the target has no recipe now); another value is a 409.
 * - remove(): closes the current version without a successor (the target has no recipe from now on).
 * - copy(): the current recipe of one target becomes a new version on others.
 *
 * Rules (422, Uzbek messages, keyed like the request: `lines.N.field`, `yield_quantity`):
 * - at least one line, at most MAX_LINES, an ingredient once;
 * - the ingredient is the store's, not archived (unless the current version already has it), and has a base unit;
 * - the line's unit is of the ingredient's family (g/kg for kg, ml/l for l, piece for piece);
 * - quantity is not 0, at most 3 decimals; NEGATIVE only in a modifier's recipe ("piyozsiz" takes 20 g away);
 * - loss_percent 0..95 (gross = quantity / (1 - loss / 100));
 * - a prepared ingredient's recipe names raw ingredients only: one nesting level, no cycle can be written;
 * - yield_quantity > 0 (default 1); the yield unit is set by the server (RecipeTargets::yieldUnit).
 *
 * Every write is audited (recipe.saved / recipe.removed / recipe.copied) and moves the store's CostingRevision.
 */
final class Recipes
{
    public const MAX_LINES = 100;

    public const MAX_LOSS_PERCENT = '95';

    /**
     * The most one line may take, in the ingredient's BASE unit (kg, l, piece), whatever unit it is typed in: ten
     * tonnes (a qozon takes hundreds of kg, nobody cooks more). Catches "kg" chosen for "g" on large figures; the
     * sweeper has its own guard for a cost that does not fit its columns (CostSweeper::fitted()).
     */
    public const MAX_BASE_QUANTITY = '10000';

    /** The most targets of one copy */
    public const MAX_COPY_TARGETS = 50;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly RecipeTargets $targets,
    ) {}

    /** The version in force now, with its lines and their ingredients; null: no recipe. */
    public function current(int $storeId, RecipeTarget $target, int $targetId): ?Recipe
    {
        return Recipe::where('store_id', $storeId)->ofTarget($target, $targetId)->current()->with('lines.ingredient')->first();
    }

    /** The version that was in force at $instant; null: none then. */
    public function at(int $storeId, RecipeTarget $target, int $targetId, CarbonInterface $instant): ?Recipe
    {
        return Recipe::where('store_id', $storeId)->ofTarget($target, $targetId)->validAt($instant)->with('lines.ingredient')
            ->orderByDesc('version_no')->first();
    }

    /**
     * The versions of the target, newest first, each with its lines.
     *
     * @return Collection<int, Recipe>
     */
    public function versions(int $storeId, RecipeTarget $target, int $targetId, int $limit = 50): Collection
    {
        return Recipe::where('store_id', $storeId)->ofTarget($target, $targetId)->with(['lines', 'author:id,name'])
            ->orderByDesc('version_no')->limit(max(1, min(200, $limit)))->get();
    }

    /**
     * Saves the target's recipe as a new version and returns the version in force after the call, with its lines.
     * `$recipe->wasRecentlyCreated` is false when the save was identical to the current version (nothing written).
     *
     * @param  array{yield_quantity?: int|float|string|null, note?: string|null, lines: list<array{ingredient_id: int|string, quantity: int|float|string, unit: RecipeUnit|string, loss_percent?: int|float|string|null}>}  $data
     * @param  int  $expectedVersion  the version_no the caller edited; 0: the target had no recipe
     *
     * @throws PosActionException 404 `target_not_found`; 409 `version_conflict` (data.version: the current version_no, 0 = none)
     * @throws ValidationException 422
     */
    public function save(int $storeId, RecipeTarget $target, int $targetId, array $data, int $expectedVersion, ?User $actor = null, RecipeSource $source = RecipeSource::MANUAL): Recipe
    {
        $model = $this->target($storeId, $target, $targetId);

        return DB::transaction(function () use ($storeId, $target, $targetId, $model, $data, $expectedVersion, $actor, $source) {
            $this->lock($target, $targetId);
            $current = $this->current($storeId, $target, $targetId);
            $this->assertVersion($current, $expectedVersion);

            $form = $this->normalize($storeId, $target, $model, $data, $current);
            if ($current !== null && $this->same($current, $form)) {
                return $current;
            }

            $now = now()->startOfSecond();
            if ($current !== null) {
                $current->valid_to = $now;
                $current->save();
            }

            $recipe = new Recipe([
                'store_id' => $storeId,
                $target->column() => $targetId,
                'version_no' => (int) Recipe::where('store_id', $storeId)->ofTarget($target, $targetId)->max('version_no') + 1,
                'valid_from' => $now,
                'valid_to' => null,
                'yield_quantity' => $form['yield_quantity'],
                'yield_unit' => $form['yield_unit'],
                'source' => $source,
                'note' => $form['note'],
                'created_by' => $actor?->id,
            ]);
            $recipe->save();
            foreach ($form['lines'] as $line) {
                RecipeLine::create(['store_id' => $storeId, 'recipe_id' => $recipe->id] + $line);
            }
            $recipe->load('lines.ingredient');

            $this->audit->record(
                'recipe.saved',
                $recipe,
                $current === null ? [] : $this->summary($current),
                $this->summary($recipe),
                ['target' => $target->value, 'target_id' => $targetId, 'name' => $this->targets->name($model), 'source' => $source->value],
                $actor === null ? [] : ['actor' => $actor],
            );
            CostingRevision::bump($storeId);

            return $recipe;
        });
    }

    /**
     * Closes the current version without a successor: the target has no recipe from now on (its versions stay, and
     * what was sold keeps its cost). Returns the closed version.
     *
     * @throws PosActionException 404 `target_not_found`, 404 `recipe_not_found`, 409 `version_conflict`
     */
    public function remove(int $storeId, RecipeTarget $target, int $targetId, int $expectedVersion, ?User $actor = null): Recipe
    {
        $model = $this->target($storeId, $target, $targetId);

        return DB::transaction(function () use ($storeId, $target, $targetId, $model, $expectedVersion, $actor) {
            $this->lock($target, $targetId);
            $current = $this->current($storeId, $target, $targetId);
            if ($current === null) {
                throw new PosActionException('recipe_not_found', 'Retsept topilmadi.', 404);
            }
            $this->assertVersion($current, $expectedVersion);

            $current->valid_to = now()->startOfSecond();
            $current->save();
            $this->audit->record(
                'recipe.removed',
                $current,
                $this->summary($current),
                [],
                ['target' => $target->value, 'target_id' => $targetId, 'name' => $this->targets->name($model)],
                $actor === null ? [] : ['actor' => $actor],
            );
            CostingRevision::bump($storeId);

            return $current;
        });
    }

    /**
     * "O'xshashidan nusxa": the current recipe of one target (lines and yield) becomes a new version on each of the
     * others. A target that already has a recipe is skipped unless `$replace`. Each target is saved on its own (one
     * that cannot take the lines, e.g. a negative line on a dish, is skipped with the reason; the others are saved).
     *
     * @param  array<int, array{target: RecipeTarget|string, id: int|string}>  $to
     * @return array{copied: list<array{target: string, id: int, version_no: int}>, skipped: list<array{target: string, id: int, reason: string, message: string}>}
     *                                                                                                                                                            reason: same | not_found | has_recipe | invalid
     *
     * @throws PosActionException 404 `target_not_found` / `recipe_not_found` (the source)
     * @throws ValidationException 422 more than MAX_COPY_TARGETS targets
     */
    public function copy(int $storeId, RecipeTarget $from, int $fromId, array $to, bool $replace = false, ?User $actor = null): array
    {
        if (count($to) > self::MAX_COPY_TARGETS) {
            throw ValidationException::withMessages(['to' => "Bir martada ko'pi bilan " . self::MAX_COPY_TARGETS . ' ta taomga nusxalanadi.']);
        }
        $this->target($storeId, $from, $fromId);
        $source = $this->current($storeId, $from, $fromId);
        if ($source === null) {
            throw new PosActionException('recipe_not_found', 'Nusxa olinadigan retsept topilmadi.', 404);
        }
        $form = [
            'yield_quantity' => (string) $source->yield_quantity,
            'note' => null,
            'lines' => $source->lines->map(fn (RecipeLine $line) => [
                'ingredient_id' => (int) $line->ingredient_id,
                'quantity' => (string) $line->quantity,
                'unit' => $line->unit,
                'loss_percent' => (string) $line->loss_percent,
            ])->values()->all(),
        ];

        $result = ['copied' => [], 'skipped' => []];
        foreach (array_values($to) as $destination) {
            $target = $destination['target'] instanceof RecipeTarget ? $destination['target'] : RecipeTarget::from((string) $destination['target']);
            $id = (int) $destination['id'];
            $skip = fn (string $reason, string $message) => ['target' => $target->value, 'id' => $id, 'reason' => $reason, 'message' => $message];

            if ($target === $from && $id === $fromId) {
                $result['skipped'][] = $skip('same', "Retseptning o'zi.");

                continue;
            }
            if ($this->targets->find($storeId, $target, $id) === null) {
                $result['skipped'][] = $skip('not_found', 'Topilmadi.');

                continue;
            }
            $existing = $this->current($storeId, $target, $id);
            if ($existing !== null && !$replace) {
                $result['skipped'][] = $skip('has_recipe', 'Retsepti bor.');

                continue;
            }

            try {
                $saved = $this->save($storeId, $target, $id, $form, (int) ($existing->version_no ?? 0), $actor, RecipeSource::COPY);
                $result['copied'][] = ['target' => $target->value, 'id' => $id, 'version_no' => (int) $saved->version_no];
            } catch (ValidationException $e) {
                $result['skipped'][] = $skip('invalid', (string) collect($e->errors())->flatten()->first());
            } catch (PosActionException $e) {
                $result['skipped'][] = $skip($e->reason === 'version_conflict' ? 'has_recipe' : 'invalid', $e->getMessage());
            }
        }

        if ($result['copied'] !== []) {
            $this->audit->record(
                'recipe.copied',
                $source,
                [],
                ['copied' => $result['copied']],
                ['from' => ['target' => $from->value, 'id' => $fromId], 'replace' => $replace, 'skipped' => count($result['skipped'])],
                $actor === null ? [] : ['actor' => $actor],
            );
        }

        return $result;
    }

    /**
     * A version as the audit log keeps it (and as two versions are compared by a reader).
     *
     * @return array{version_no: int, yield: string, lines: list<string>}
     */
    public function summary(Recipe $recipe): array
    {
        return [
            'version_no' => (int) $recipe->version_no,
            'yield' => Quantity::of((string) $recipe->yield_quantity)->format() . ' ' . $recipe->yield_unit->label(),
            'lines' => $recipe->lines->map(function (RecipeLine $line) {
                $loss = BigDecimal::of((string) $line->loss_percent);

                return ($line->ingredient->name ?? "#{$line->ingredient_id}") . ': ' . Quantity::of((string) $line->quantity)->format() . ' ' . $line->unit->label()
                    . ($loss->isZero() ? '' : ' (yo\'qotish ' . rtrim(rtrim($loss->__toString(), '0'), '.') . ' %)');
            })->values()->all(),
        ];
    }

    private function target(int $storeId, RecipeTarget $target, int $targetId): Model
    {
        $model = $this->targets->find($storeId, $target, $targetId);
        if ($model === null) {
            throw new PosActionException('target_not_found', 'Topilmadi.', 404);
        }

        return $model;
    }

    /**
     * One writer per target at a time (a transaction-level advisory lock: no row of the menu is locked, the till is
     * not touched). The second of two parallel saves then meets the first one's version and gets its 409.
     */
    private function lock(RecipeTarget $target, int $targetId): void
    {
        DB::selectOne('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["recipe:{$target->value}:{$targetId}"]);
    }

    private function assertVersion(?Recipe $current, int $expectedVersion): void
    {
        $version = (int) ($current->version_no ?? 0);
        if ($version !== $expectedVersion) {
            throw PosActionException::conflict('version_conflict', "Retsept boshqa joyda o'zgartirilgan: sahifani yangilang.", ['version' => $version]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{yield_quantity: string, yield_unit: MenuUnit, note: string|null, lines: list<array{ingredient_id: int, quantity: string, unit: string, loss_percent: string, sort_order: int}>}
     */
    private function normalize(int $storeId, RecipeTarget $target, Model $model, array $data, ?Recipe $current): array
    {
        if ($target === RecipeTarget::INGREDIENT && $model instanceof Ingredient) {
            if ($model->kind !== IngredientKind::PREPARED) {
                throw ValidationException::withMessages(['target' => "{$model->name}: retsept faqat yarim tayyor mahsulotga yoziladi."]);
            }
            if ($model->isArchived()) {
                throw ValidationException::withMessages(['target' => "{$model->name}: arxivda."]);
            }
            if ($model->base_unit === null) {
                throw ValidationException::withMessages(['target' => "{$model->name}: avval o'lchov birligini tanlang (kg, l yoki dona)."]);
            }
        }

        $yield = Quantity::tryOf($data['yield_quantity'] ?? 1);
        if ($yield === null || !$yield->isPositive() || $yield->isGreaterThan('999999999')) {
            throw ValidationException::withMessages(['yield_quantity' => "Chiqish miqdori 0 dan katta son bo'lsin (ko'pi bilan 3 xona kasr)."]);
        }

        $lines = array_values((array) ($data['lines'] ?? []));
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => "Retseptda kamida bitta masalliq bo'lsin."]);
        }
        if (count($lines) > self::MAX_LINES) {
            throw ValidationException::withMessages(['lines' => "Retseptda ko'pi bilan " . self::MAX_LINES . " ta masalliq bo'ladi."]);
        }

        $ingredients = Ingredient::where('store_id', $storeId)->whereIn('id', array_map(fn ($line) => (int) ($line['ingredient_id'] ?? 0), $lines))->get()->keyBy('id');
        $kept = $current === null ? [] : $current->lines->pluck('ingredient_id')->map(fn ($id) => (int) $id)->all();

        $normalized = [];
        $seen = [];
        foreach ($lines as $i => $line) {
            $ingredient = $ingredients->get((int) ($line['ingredient_id'] ?? 0));
            if (!$ingredient instanceof Ingredient) {
                throw ValidationException::withMessages(["lines.{$i}.ingredient_id" => 'Masalliq topilmadi.']);
            }
            if (isset($seen[$ingredient->id])) {
                throw ValidationException::withMessages(["lines.{$i}.ingredient_id" => "{$ingredient->name} retseptda ikki marta yozilgan."]);
            }
            $seen[$ingredient->id] = true;
            if ($ingredient->isArchived() && !in_array((int) $ingredient->id, $kept, true)) {
                throw ValidationException::withMessages(["lines.{$i}.ingredient_id" => "{$ingredient->name} arxivda: retseptga qo'shib bo'lmaydi."]);
            }
            if ($target === RecipeTarget::INGREDIENT && ($ingredient->kind !== IngredientKind::RAW || (int) $ingredient->id === (int) $model->getKey())) {
                throw ValidationException::withMessages(["lines.{$i}.ingredient_id" => "Yarim tayyor mahsulot retseptiga faqat oddiy masalliq yoziladi ({$ingredient->name} yarim tayyor)."]);
            }
            if ($ingredient->base_unit === null) {
                throw ValidationException::withMessages(["lines.{$i}.ingredient_id" => "{$ingredient->name}: avval o'lchov birligini tanlang (kg, l yoki dona)."]);
            }

            $unit = ($line['unit'] ?? null) instanceof RecipeUnit ? $line['unit'] : RecipeUnit::tryFrom((string) ($line['unit'] ?? ''));
            if ($unit === null || !$unit->fits($ingredient->base_unit)) {
                $allowed = implode(', ', array_map(fn (RecipeUnit $option) => $option->label(), RecipeUnit::forBase($ingredient->base_unit)));

                throw ValidationException::withMessages(["lines.{$i}.unit" => "{$ingredient->name} {$ingredient->base_unit->label()} bilan o'lchanadi: birlik {$allowed} bo'lsin."]);
            }

            $quantity = Quantity::tryOf($line['quantity'] ?? null);
            if ($quantity === null || $quantity->isZero() || $quantity->isGreaterThan('999999999') || $quantity->isLessThan('-999999999')) {
                throw ValidationException::withMessages(["lines.{$i}.quantity" => "{$ingredient->name}: miqdor 0 bo'lmagan son bo'lsin (ko'pi bilan 3 xona kasr)."]);
            }
            if (BigRational::of($quantity->toString())->multipliedBy($unit->toBase())->abs()->isGreaterThan(self::MAX_BASE_QUANTITY)) {
                throw ValidationException::withMessages(["lines.{$i}.quantity" => "{$ingredient->name}: miqdor juda katta ({$quantity->toString()} {$unit->label()}). Bir qatorda ko'pi bilan " . self::MAX_BASE_QUANTITY . " {$ingredient->base_unit->label()} bo'ladi: birlikni tekshiring (kg o'rniga g emasmi?)."]);
            }
            if (!$quantity->isPositive() && $target !== RecipeTarget::MODIFIER) {
                throw ValidationException::withMessages(["lines.{$i}.quantity" => "{$ingredient->name}: manfiy miqdor faqat qo'shimcha (modifikator) retseptida bo'ladi."]);
            }

            $normalized[] = [
                'ingredient_id' => (int) $ingredient->id,
                'quantity' => $quantity->toString(),
                'unit' => $unit->value,
                'loss_percent' => $this->loss($line['loss_percent'] ?? null, $i, (string) $ingredient->name),
                'sort_order' => $i,
            ];
        }

        $note = isset($data['note']) ? trim((string) $data['note']) : '';

        return [
            'yield_quantity' => $yield->toString(),
            'yield_unit' => $this->targets->yieldUnit($model),
            'note' => $note === '' ? null : mb_substr($note, 0, 255),
            'lines' => $normalized,
        ];
    }

    private function loss(mixed $value, int $i, string $name): string
    {
        if ($value === null || $value === '') {
            return '0.00';
        }
        $text = is_float($value) ? rtrim(rtrim(sprintf('%.4F', $value), '0'), '.') : trim((string) (is_scalar($value) ? $value : 'x'));
        $text = $text === '' ? '0' : $text;

        try {
            if (preg_match('/^\d{1,3}(\.\d{1,2})?\z/', $text) !== 1) {
                throw new \InvalidArgumentException();
            }
            $loss = BigDecimal::of($text);
            if ($loss->isGreaterThan(self::MAX_LOSS_PERCENT)) {
                throw new \InvalidArgumentException();
            }

            return $loss->toScale(2)->__toString();
        } catch (\InvalidArgumentException|MathException) {
            throw ValidationException::withMessages(["lines.{$i}.loss_percent" => "{$name}: yo'qotish 0 dan " . self::MAX_LOSS_PERCENT . " % gacha bo'lsin (ko'pi bilan 2 xona kasr)."]);
        }
    }

    /**
     * @param  array{yield_quantity: string, yield_unit: MenuUnit, note: string|null, lines: list<array{ingredient_id: int, quantity: string, unit: string, loss_percent: string, sort_order: int}>}  $form
     */
    private function same(Recipe $current, array $form): bool
    {
        $lines = $current->lines->values()->map(fn (RecipeLine $line, int $i) => [
            'ingredient_id' => (int) $line->ingredient_id,
            'quantity' => (string) $line->quantity,
            'unit' => $line->unit->value,
            'loss_percent' => (string) $line->loss_percent,
            'sort_order' => $i,
        ])->all();

        return (string) $current->yield_quantity === $form['yield_quantity']
            && $current->yield_unit === $form['yield_unit']
            && $current->note === $form['note']
            && $lines === $form['lines'];
    }
}

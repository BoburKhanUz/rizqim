<?php

namespace Tests\Feature\Costing\Domain;

use App\Domain\Pos\Costing\RecipeView;
use App\Enums\RecipeTarget;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Costing\Sweep\SoldLineFixtures;
use Tests\TestCase;

/**
 * A1 money review (S1, S6): a recipe line cannot hold tonnes of an ingredient, and the editor is told when a dish's
 * yield is counted in batch units (not in what the till sells).
 */
class CostingReviewTest extends TestCase
{
    use RefreshDatabase;
    use SoldLineFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCostedMenu();
    }

    /** S1: a line's quantity is capped in the ingredient's base unit (kg, l, piece), whatever unit it is typed in. */
    public function test_a_recipe_line_is_capped_in_base_units(): void
    {
        // A qozon may take 500 kg; nobody cooks 20 tonnes
        $this->recipe(RecipeTarget::PRODUCT, $this->variant->product_id, [[$this->meat, 500, 'kg']]);
        $this->recipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 999999, 'g']]);

        foreach ([[20000, 'kg'], [10000001, 'g']] as [$quantity, $unit]) {
            try {
                $this->recipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, $quantity, $unit]]);
                $this->fail("{$quantity} {$unit} was accepted");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('lines.0.quantity', $e->errors());
            }
        }
    }

    /** S6: a dish sold by the batch (qozon) or in parts of a batch counts its recipe's yield in batch units. */
    public function test_the_editor_is_told_when_the_yield_is_in_batch_units(): void
    {
        $view = app(RecipeView::class);
        $productId = (int) $this->variant->product_id;
        $this->assertFalse($view->show($this->store->id, RecipeTarget::PRODUCT, $productId)['yield_in_batch_units']);
        $this->assertFalse($view->show($this->store->id, RecipeTarget::VARIANT, $this->variant->id)['yield_in_batch_units']);

        // "0.7 porsiya": the dish's recipe gives batch units, the variant takes 0.7 of one
        ProductVariant::whereKey($this->variant->id)->update(['batch_consumption' => '0.7']);
        $this->assertTrue($view->show($this->store->id, RecipeTarget::PRODUCT, $productId)['yield_in_batch_units']);
        // The variant's own recipe is always per unit sold
        $this->assertFalse($view->show($this->store->id, RecipeTarget::VARIANT, $this->variant->id)['yield_in_batch_units']);

        ProductVariant::whereKey($this->variant->id)->update(['batch_consumption' => '1']);
        Product::whereKey($productId)->update(['batch_tracked' => true]);
        $this->assertTrue($view->show($this->store->id, RecipeTarget::PRODUCT, $productId)['yield_in_batch_units']);
    }
}

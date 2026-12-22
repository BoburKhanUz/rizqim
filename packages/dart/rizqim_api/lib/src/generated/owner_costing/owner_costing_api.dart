// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/delete_v1_owner_costing_ingredients_id_response.dart';
import '../models/delete_v1_owner_costing_recipes_target_id_response.dart';
import '../models/get_v1_owner_costing_ingredients_id_prices_response.dart';
import '../models/get_v1_owner_costing_ingredients_response.dart';
import '../models/get_v1_owner_costing_menu_response.dart';
import '../models/get_v1_owner_costing_recipes_target_id_response.dart';
import '../models/get_v1_owner_costing_targets_response.dart';
import '../models/patch_v1_owner_costing_ingredients_id_response.dart';
import '../models/post_v1_owner_costing_ingredients_id_restore_response.dart';
import '../models/post_v1_owner_costing_ingredients_prices_response.dart';
import '../models/post_v1_owner_costing_ingredients_response.dart';
import '../models/post_v1_owner_costing_menu_what_if_response.dart';
import '../models/post_v1_owner_costing_recipes_copy_response.dart';
import '../models/post_v1_owner_costing_recipes_import_osh_preview_response.dart';
import '../models/post_v1_owner_costing_recipes_import_osh_response.dart';
import '../models/put_v1_owner_costing_ingredients_id_price_response.dart';
import '../models/put_v1_owner_costing_recipes_target_id_response.dart';
import '../models/v1_owner_costing_ingredients_id_price_request_body.dart';
import '../models/v1_owner_costing_ingredients_id_request_body.dart';
import '../models/v1_owner_costing_ingredients_prices_request_body.dart';
import '../models/v1_owner_costing_ingredients_request_body.dart';
import '../models/v1_owner_costing_menu_what_if_request_body.dart';
import '../models/v1_owner_costing_recipes_copy_request_body.dart';
import '../models/v1_owner_costing_recipes_import_osh_preview_request_body.dart';
import '../models/v1_owner_costing_recipes_import_osh_request_body.dart';
import '../models/v1_owner_costing_recipes_target_id_request_body.dart';

part 'owner_costing_api.g.dart';

@RestApi()
abstract class OwnerCostingApi {
  factory OwnerCostingApi(Dio dio, {String? baseUrl}) = _OwnerCostingApi;

  /// Masalliqlar.
  ///
  /// `ingredients[]`: `id`, `uuid`, `name`, `base_unit` (kg | l | piece; null: an old stop-list ingredient whose unit.
  /// is not chosen yet), `kind` (raw | prepared), `supplier_note`, `archived`, `price` (so'm per base unit, 4.
  /// decimals: a raw ingredient's journal price, a prepared one's recipe cost; null: none), `price_since`,.
  /// `price_missing`, `has_recipe` (a prepared ingredient with a recipe), `used_in` (recipes in force that name it),.
  /// `locked` (its base unit and kind cannot change any more).
  ///
  /// [archived] - 1: the archived ingredients instead of the active ones.
  ///
  /// [kind] - raw | prepared.
  @GET('/v1/owner/costing/ingredients')
  Future<GetV1OwnerCostingIngredientsResponse> costingIngredientIndex({
    @Query('archived') bool? archived,
    @Query('kind') String? kind,
  });

  /// Add an ingredient.
  ///
  /// `name` is unique in the store (case-insensitive); an archived ingredient of that name comes back instead.
  /// `kind` prepared: a semi-finished product whose price is its own recipe's cost.
  /// (PUT /owner/costing/recipes/ingredient/{id}).
  @POST('/v1/owner/costing/ingredients')
  Future<PostV1OwnerCostingIngredientsResponse> costingIngredientStore({
    @Body() required V1OwnerCostingIngredientsRequestBody body,
  });

  /// Today's market prices ("Bugungi bozor narxlari").
  ///
  /// Up to 200 prices in one save, all or nothing; unchanged prices are skipped. `changed` and `unchanged`:.
  /// ingredient ids. 422 `prices.N.ingredient_id` (not the store's, or twice) / `prices.N.price`.
  @POST('/v1/owner/costing/ingredients/prices')
  Future<PostV1OwnerCostingIngredientsPricesResponse>
  costingIngredientSetPrices({
    @Body() required V1OwnerCostingIngredientsPricesRequestBody body,
  });

  /// Delete or archive an ingredient.
  ///
  /// An ingredient that a price or a recipe names is archived (`archived` true: kept for the history, gone from the.
  /// lists and from the stop-list); an unused one is deleted (`deleted` true).
  @DELETE('/v1/owner/costing/ingredients/{id}')
  Future<DeleteV1OwnerCostingIngredientsIdResponse> costingIngredientDestroy({
    @Path('id') required int id,
  });

  /// Edit an ingredient.
  ///
  /// `base_unit` and `kind` cannot change once a price, a recipe line or a recipe of its own names the ingredient.
  /// (`locked`): 422 on that field.
  @PATCH('/v1/owner/costing/ingredients/{id}')
  Future<PatchV1OwnerCostingIngredientsIdResponse> costingIngredientUpdate({
    @Path('id') required int id,
    @Body() V1OwnerCostingIngredientsIdRequestBody? body,
  });

  /// Set an ingredient's price.
  ///
  /// In force from now (no backdating); the old prices stay in the journal and what was sold keeps its cost. The.
  /// same price as now writes nothing (`changed` false). 422 `price`: not a decimal >= 0 with up to 4 decimals, a.
  /// prepared or archived ingredient, or one whose base unit is not chosen.
  @PUT('/v1/owner/costing/ingredients/{id}/price')
  Future<PutV1OwnerCostingIngredientsIdPriceResponse>
  costingIngredientSetPrice({
    @Path('id') required int id,
    @Body() required V1OwnerCostingIngredientsIdPriceRequestBody body,
  });

  /// An ingredient's price journal.
  ///
  /// Newest first. `prices[]`: `id`, `price` (4 decimals), `effective_from`, `source` (manual), `note`, `author`.
  /// (who set it). A prepared ingredient has none (its recipe prices it).
  ///
  /// [limit] - How many rows (1..500, default 50).
  @GET('/v1/owner/costing/ingredients/{id}/prices')
  Future<GetV1OwnerCostingIngredientsIdPricesResponse> costingIngredientPrices({
    @Path('id') required int id,
    @Query('limit') int? limit,
  });

  /// Bring an archived ingredient back
  @POST('/v1/owner/costing/ingredients/{id}/restore')
  Future<PostV1OwnerCostingIngredientsIdRestoreResponse>
  costingIngredientRestore({@Path('id') required int id});

  /// The menu's margin table ("Taomlar foydasi").
  ///
  /// - `rows[]`, one per variant on sale: `product_id`, `product_name`, `category_id`, `category_name`,.
  ///   `variant_id`, `variant_name`, `unit`, `price`, `status` (ok | no_recipe | price_missing), `unit_cost`,.
  ///   `food_cost_percent` (cost / price x 100), `margin` (price - cost), `margin_percent`, `loss_making`.
  ///   (margin < 0), `missing` (ingredient ids without a price), `inherited` (costed by the dish's recipe x.
  ///   batch_consumption), `recipe_target` (variant | product | null) with `recipe_target_id` (where the recipe is.
  ///   written), `version_no`, `shared_recipe_warning`. The figures are null unless `status` is ok.
  /// - `modifiers[]` (those with a recipe): `modifier_id`, `name`, `group_id`, `group_name`, `price_delta`, `status`,.
  ///   `unit_cost` (may be negative), `margin`, `missing`, `version_no`.
  /// - `summary` (the whole store, whatever the filters): `dishes`, `with_recipe`, `no_recipe`, `price_missing`,.
  ///   `loss_making`, `avg_food_cost_percent`.
  /// - `missing_ingredients[]`: {id, name}.
  ///
  /// Combos and daily sets are not listed (they cost what their parts cost). Remembered for a minute; a price or a.
  /// recipe write shows at once.
  ///
  /// [categoryId] - Only the dishes of this category.
  ///
  /// [status] - ok | no_recipe | price_missing | loss (margin below 0).
  ///
  /// [sort] - name (default: the menu order) | price | unit_cost | food_cost_percent | margin | margin_percent.
  ///
  /// [direction] - asc | desc (default: desc for a figure). Rows without the figure come last.
  @GET('/v1/owner/costing/menu')
  Future<GetV1OwnerCostingMenuResponse> costingMenuIndex({
    @Query('category_id') int? categoryId,
    @Query('status') String? status,
    @Query('sort') String? sort,
    @Query('direction') String? direction,
  });

  /// What if an ingredient's price changes ("Nima bo'lsa").
  ///      *.
  ///      * "Go'sht 95 000 emas, 110 000 bo'lsa": up to 20 raw ingredients with another price. Nothing is stored.
  /// - `prices[]`: `ingredient_id`, `name`, `base_unit`, `price_now`, `price_if`.
  /// - `rows[]`: as the margin table's, with `status_now` / `status_if`, `unit_cost_now` / `unit_cost_if`,.
  ///   `food_cost_percent_now` / `_if`, `margin_now` / `margin_if`, `margin_percent_now` / `_if`, `delta`.
  ///   (unit_cost_if - unit_cost_now; null unless both are known) and `affected`.
  /// - `modifiers[]`: with `status_now` / `status_if`, `unit_cost_now` / `unit_cost_if`, `delta`, `affected`.
  /// - `summary`: `now` and `if` (each as the margin table's summary), `affected` (rows that change).
  ///
  /// 422 `prices.N.ingredient_id` (not the store's, twice, prepared, without a base unit), `prices.N.price`.
  @POST('/v1/owner/costing/menu/what-if')
  Future<PostV1OwnerCostingMenuWhatIfResponse> costingMenuWhatIf({
    @Body() required V1OwnerCostingMenuWhatIfRequestBody body,
  });

  /// Copy a recipe to other dishes ("O'xshashidan nusxa").
  ///
  /// The recipe in force of `from` (lines and yield) becomes a new version on each of `to` (up to 50). A target that.
  /// already has a recipe is skipped unless `replace`. `copied[]`: {target, id, version_no}; `skipped[]`: {target,.
  /// id, reason (same | has_recipe | invalid), message}. An unknown or foreign `to` target: 422 `to.N.id`, nothing copied. 404 `target_not_found` / `recipe_not_found`.
  /// about `from`.
  @POST('/v1/owner/costing/recipes/copy')
  Future<PostV1OwnerCostingRecipesCopyResponse> recipeCopy({
    @Body() required V1OwnerCostingRecipesCopyRequestBody body,
  });

  /// Osh norms as a recipe: save.
  ///
  /// Creates the ingredients the store does not have yet and saves the dish's recipe from the calculator's norms.
  /// (source osh_calculator), in one transaction. The calculator itself is not changed. Answers as GET of the dish's.
  /// recipe, plus `saved`. 422 `yield_quantity` (none given and none derivable), `lines` (no norms, or a unit.
  /// conflict); 409 `version_conflict`.
  @POST('/v1/owner/costing/recipes/import-osh')
  Future<PostV1OwnerCostingRecipesImportOshResponse> recipeOshImport({
    @Body() required V1OwnerCostingRecipesImportOshRequestBody body,
  });

  /// Osh norms as a recipe: the proposal ("Osh me'yorlaridan").
  ///
  /// Reads the banquet osh calculator's norms (per 1 kg of rice) and proposes a recipe of the dish; writes nothing.
  /// `product_id`, `product_name`, `in_calculator`, `persons_per_kg`, `yield_quantity` (null with `yield_missing`.
  /// true: the owner types it), `yield_unit`, `portion_grams`, `current_version` (send it back as.
  /// `expected_version`), `lines[]`: `name`, `ingredient_id` (null: will be created), `exists`, `quantity`, `unit`,.
  /// `base_unit`, `unit_conflict` (the store has this ingredient in another unit family: fix it first).
  @POST('/v1/owner/costing/recipes/import-osh/preview')
  Future<PostV1OwnerCostingRecipesImportOshPreviewResponse> recipeOshPreview({
    @Body() required V1OwnerCostingRecipesImportOshPreviewRequestBody body,
  });

  /// A recipe.
  ///
  /// - `target`, `target_id`, `name`, `yield_unit` (the unit the yield is counted in: set by the server).
  /// - `recipe` (null: none now): `id`, `uuid`, `version_no`, `valid_from`, `valid_to`, `yield_quantity`,.
  ///   `yield_unit`, `source` (manual | copy | osh_calculator), `note`, `unit_cost` (one unit of the yield at today's.
  ///   prices, 4 decimals), `status` (ok | price_missing), `missing` (ingredient ids without a price), `lines[]`:.
  ///   `ingredient_id`, `name`, `base_unit`, `kind`, `archived`, `quantity`, `unit` (g | kg | ml | l | piece),.
  ///   `loss_percent`, `gross_quantity` (quantity / (1 - loss / 100)), `unit_price` (so'm per base unit), `cost`.
  ///   (2 decimals), `price_missing`.
  /// - `inherited` (a variant without a recipe of its own whose dish has one, else null): `product_id`,.
  ///   `version_no`, `batch_consumption`, `unit_cost`, `status`, `missing`.
  /// - `versions[]` (newest first): `version_no`, `valid_from`, `valid_to`, `source`, `note`, `author`,.
  ///   `unit_cost_then`, `status_then` (at the prices in force when the version started).
  ///
  /// [target] - product | variant | modifier | ingredient.
  ///
  /// [versions] - How many versions to list (1..100, default 20).
  @GET('/v1/owner/costing/recipes/{target}/{id}')
  Future<GetV1OwnerCostingRecipesTargetIdResponse> recipeShow({
    @Path('id') required int id,
    @Path('target') required String target,
    @Query('versions') int? versions,
  });

  /// Save a recipe (a new version).
  ///
  /// A save identical to the version in force writes nothing (`saved` false). Answers as GET, plus `saved`.
  /// 422: `lines.N.ingredient_id` (not the store's, twice, archived, no base unit, a prepared one inside a prepared.
  /// ingredient's recipe), `lines.N.unit` (not of the ingredient's family: g/kg for kg, ml/l for l, piece),.
  /// `lines.N.quantity` (0, more than 3 decimals, negative outside a modifier's recipe), `lines.N.loss_percent`.
  /// (0..95), `yield_quantity` (> 0), `target` (an ingredient that is not prepared). 409 `version_conflict`.
  ///
  /// [target] - product | variant | modifier | ingredient.
  @PUT('/v1/owner/costing/recipes/{target}/{id}')
  Future<PutV1OwnerCostingRecipesTargetIdResponse> recipeSave({
    @Path('id') required int id,
    @Path('target') required String target,
    @Body() required V1OwnerCostingRecipesTargetIdRequestBody body,
  });

  /// Remove a recipe.
  ///
  /// Closes the version in force without a successor: the target has no recipe from now on (its versions stay, and.
  /// what was sold keeps its cost). Answers as GET. 404 `recipe_not_found`, 409 `version_conflict`.
  ///
  /// [target] - product | variant | modifier | ingredient.
  ///
  /// [expectedVersion] - The version_no in force that the caller saw.
  @DELETE('/v1/owner/costing/recipes/{target}/{id}')
  Future<DeleteV1OwnerCostingRecipesTargetIdResponse> recipeDestroy({
    @Path('id') required int id,
    @Path('target') required String target,
    @Query('expected_version') required int expectedVersion,
  });

  /// What a recipe can be written for (the editor's picker).
  ///
  /// The store's dishes with their variants (`type` product), its variants (variant), modifiers (modifier) or.
  /// prepared ingredients (ingredient), by name, each with whether it has a recipe now. Only what the picker shows:.
  /// `target`, `id`, `name`, `category_id`, `category_name`, `group_name` (a modifier's group), `price` (a variant's.
  /// selling price, a modifier's price delta; null otherwise), `unit`, `is_active`, `has_recipe`, `variants[]` (of a.
  /// dish: `id`, `name`, `price`, `unit`, `is_active`, `has_recipe`). Deleted items are not listed. A caller with.
  /// costs.view alone reads it (no menu permission needed).
  ///
  /// [type] - product (default) | variant | modifier | ingredient (the prepared ones).
  ///
  /// [search] - A part of the name (case-insensitive).
  ///
  /// [limit] - How many rows (1..1000, default 500).
  @GET('/v1/owner/costing/targets')
  Future<GetV1OwnerCostingTargetsResponse> recipeTargets({
    @Query('type') String? type,
    @Query('search') String? search,
    @Query('limit') int? limit,
  });
}

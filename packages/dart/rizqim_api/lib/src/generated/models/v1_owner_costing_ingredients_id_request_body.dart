// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'menu_unit.dart';
import 'ingredient_kind.dart';

part 'v1_owner_costing_ingredients_id_request_body.g.dart';

@JsonSerializable()
class V1OwnerCostingIngredientsIdRequestBody {
  const V1OwnerCostingIngredientsIdRequestBody({
    this.name,
    this.baseUnit,
    this.kind,
    this.supplierNote,
  });

  factory V1OwnerCostingIngredientsIdRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1OwnerCostingIngredientsIdRequestBodyFromJson(json);

  final String? name;
  @JsonKey(name: 'base_unit')
  final MenuUnit? baseUnit;
  final IngredientKind? kind;
  @JsonKey(name: 'supplier_note')
  final String? supplierNote;

  Map<String, Object?> toJson() =>
      _$V1OwnerCostingIngredientsIdRequestBodyToJson(this);
}

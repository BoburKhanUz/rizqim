// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_owner_costing_ingredients_id_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1OwnerCostingIngredientsIdRequestBody
_$V1OwnerCostingIngredientsIdRequestBodyFromJson(Map<String, dynamic> json) =>
    V1OwnerCostingIngredientsIdRequestBody(
      name: json['name'] as String?,
      baseUnit: json['base_unit'] == null
          ? null
          : MenuUnit.fromJson(json['base_unit'] as String),
      kind: json['kind'] == null
          ? null
          : IngredientKind.fromJson(json['kind'] as String),
      supplierNote: json['supplier_note'] as String?,
    );

Map<String, dynamic> _$V1OwnerCostingIngredientsIdRequestBodyToJson(
  V1OwnerCostingIngredientsIdRequestBody instance,
) => <String, dynamic>{
  'name': instance.name,
  'base_unit': instance.baseUnit,
  'kind': instance.kind,
  'supplier_note': instance.supplierNote,
};

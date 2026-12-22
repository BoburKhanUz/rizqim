// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_owner_costing_ingredients_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1OwnerCostingIngredientsRequestBody
_$V1OwnerCostingIngredientsRequestBodyFromJson(Map<String, dynamic> json) =>
    V1OwnerCostingIngredientsRequestBody(
      name: json['name'] as String,
      baseUnit: MenuUnit.fromJson(json['base_unit'] as String),
      kind: json['kind'] == null
          ? null
          : IngredientKind.fromJson(json['kind'] as String),
      supplierNote: json['supplier_note'] as String?,
    );

Map<String, dynamic> _$V1OwnerCostingIngredientsRequestBodyToJson(
  V1OwnerCostingIngredientsRequestBody instance,
) => <String, dynamic>{
  'name': instance.name,
  'base_unit': instance.baseUnit,
  'kind': instance.kind,
  'supplier_note': instance.supplierNote,
};

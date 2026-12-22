// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_owner_costing_recipes_import_osh_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1OwnerCostingRecipesImportOshRequestBody
_$V1OwnerCostingRecipesImportOshRequestBodyFromJson(
  Map<String, dynamic> json,
) => V1OwnerCostingRecipesImportOshRequestBody(
  productId: (json['product_id'] as num).toInt(),
  expectedVersion: (json['expected_version'] as num).toInt(),
  yieldQuantity: json['yield_quantity'] as num?,
);

Map<String, dynamic> _$V1OwnerCostingRecipesImportOshRequestBodyToJson(
  V1OwnerCostingRecipesImportOshRequestBody instance,
) => <String, dynamic>{
  'product_id': instance.productId,
  'expected_version': instance.expectedVersion,
  'yield_quantity': instance.yieldQuantity,
};

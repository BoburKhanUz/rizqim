// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_owner_costing_recipes_target_id_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1OwnerCostingRecipesTargetIdRequestBody
_$V1OwnerCostingRecipesTargetIdRequestBodyFromJson(Map<String, dynamic> json) =>
    V1OwnerCostingRecipesTargetIdRequestBody(
      expectedVersion: (json['expected_version'] as num).toInt(),
      lines: (json['lines'] as List<dynamic>)
          .map((e) => Lines5.fromJson(e as Map<String, dynamic>))
          .toList(),
      yieldQuantity: json['yield_quantity'] as num?,
      note: json['note'] as String?,
    );

Map<String, dynamic> _$V1OwnerCostingRecipesTargetIdRequestBodyToJson(
  V1OwnerCostingRecipesTargetIdRequestBody instance,
) => <String, dynamic>{
  'expected_version': instance.expectedVersion,
  'yield_quantity': instance.yieldQuantity,
  'note': instance.note,
  'lines': instance.lines,
};

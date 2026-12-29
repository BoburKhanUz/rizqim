// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'patch_v1_owner_costing_ingredients_id_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PatchV1OwnerCostingIngredientsIdResponse
_$PatchV1OwnerCostingIngredientsIdResponseFromJson(Map<String, dynamic> json) =>
    PatchV1OwnerCostingIngredientsIdResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data124.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PatchV1OwnerCostingIngredientsIdResponseToJson(
  PatchV1OwnerCostingIngredientsIdResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'put_v1_owner_costing_recipes_target_id_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PutV1OwnerCostingRecipesTargetIdResponse
_$PutV1OwnerCostingRecipesTargetIdResponseFromJson(Map<String, dynamic> json) =>
    PutV1OwnerCostingRecipesTargetIdResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data151.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PutV1OwnerCostingRecipesTargetIdResponseToJson(
  PutV1OwnerCostingRecipesTargetIdResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

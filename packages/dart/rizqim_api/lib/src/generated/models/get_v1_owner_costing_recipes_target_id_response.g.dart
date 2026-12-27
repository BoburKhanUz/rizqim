// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_costing_recipes_target_id_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerCostingRecipesTargetIdResponse
_$GetV1OwnerCostingRecipesTargetIdResponseFromJson(Map<String, dynamic> json) =>
    GetV1OwnerCostingRecipesTargetIdResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data122.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$GetV1OwnerCostingRecipesTargetIdResponseToJson(
  GetV1OwnerCostingRecipesTargetIdResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

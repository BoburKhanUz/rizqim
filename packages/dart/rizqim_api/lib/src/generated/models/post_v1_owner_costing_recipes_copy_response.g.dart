// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_costing_recipes_copy_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerCostingRecipesCopyResponse
_$PostV1OwnerCostingRecipesCopyResponseFromJson(Map<String, dynamic> json) =>
    PostV1OwnerCostingRecipesCopyResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data135.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1OwnerCostingRecipesCopyResponseToJson(
  PostV1OwnerCostingRecipesCopyResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

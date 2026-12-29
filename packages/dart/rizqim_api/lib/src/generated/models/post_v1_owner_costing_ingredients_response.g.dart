// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_costing_ingredients_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerCostingIngredientsResponse
_$PostV1OwnerCostingIngredientsResponseFromJson(Map<String, dynamic> json) =>
    PostV1OwnerCostingIngredientsResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data123.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1OwnerCostingIngredientsResponseToJson(
  PostV1OwnerCostingIngredientsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

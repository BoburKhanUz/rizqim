// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_costing_ingredients_id_restore_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerCostingIngredientsIdRestoreResponse
_$PostV1OwnerCostingIngredientsIdRestoreResponseFromJson(
  Map<String, dynamic> json,
) => PostV1OwnerCostingIngredientsIdRestoreResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data130.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1OwnerCostingIngredientsIdRestoreResponseToJson(
  PostV1OwnerCostingIngredientsIdRestoreResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

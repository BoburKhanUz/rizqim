// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_costing_recipes_import_osh_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerCostingRecipesImportOshResponse
_$PostV1OwnerCostingRecipesImportOshResponseFromJson(
  Map<String, dynamic> json,
) => PostV1OwnerCostingRecipesImportOshResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data166.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1OwnerCostingRecipesImportOshResponseToJson(
  PostV1OwnerCostingRecipesImportOshResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

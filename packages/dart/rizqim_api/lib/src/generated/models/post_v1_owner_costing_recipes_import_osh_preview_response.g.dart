// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_costing_recipes_import_osh_preview_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerCostingRecipesImportOshPreviewResponse
_$PostV1OwnerCostingRecipesImportOshPreviewResponseFromJson(
  Map<String, dynamic> json,
) => PostV1OwnerCostingRecipesImportOshPreviewResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data167.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1OwnerCostingRecipesImportOshPreviewResponseToJson(
  PostV1OwnerCostingRecipesImportOshPreviewResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

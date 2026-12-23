// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_stock_no_recipe_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerStockNoRecipeResponse _$GetV1OwnerStockNoRecipeResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerStockNoRecipeResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data272.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerStockNoRecipeResponseToJson(
  GetV1OwnerStockNoRecipeResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_costing_ingredients_prices_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerCostingIngredientsPricesResponse
_$PostV1OwnerCostingIngredientsPricesResponseFromJson(
  Map<String, dynamic> json,
) => PostV1OwnerCostingIngredientsPricesResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data138.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1OwnerCostingIngredientsPricesResponseToJson(
  PostV1OwnerCostingIngredientsPricesResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

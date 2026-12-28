// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_costing_ingredients_id_prices_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerCostingIngredientsIdPricesResponse
_$GetV1OwnerCostingIngredientsIdPricesResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerCostingIngredientsIdPricesResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data125.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerCostingIngredientsIdPricesResponseToJson(
  GetV1OwnerCostingIngredientsIdPricesResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

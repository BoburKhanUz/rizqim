// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'put_v1_owner_costing_ingredients_id_price_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PutV1OwnerCostingIngredientsIdPriceResponse
_$PutV1OwnerCostingIngredientsIdPriceResponseFromJson(
  Map<String, dynamic> json,
) => PutV1OwnerCostingIngredientsIdPriceResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data142.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PutV1OwnerCostingIngredientsIdPriceResponseToJson(
  PutV1OwnerCostingIngredientsIdPriceResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

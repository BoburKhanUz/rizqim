// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_costing_ingredients_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerCostingIngredientsResponse
_$GetV1OwnerCostingIngredientsResponseFromJson(Map<String, dynamic> json) =>
    GetV1OwnerCostingIngredientsResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data122.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$GetV1OwnerCostingIngredientsResponseToJson(
  GetV1OwnerCostingIngredientsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

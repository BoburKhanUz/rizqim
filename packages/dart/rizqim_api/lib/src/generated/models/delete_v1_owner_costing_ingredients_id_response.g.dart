// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'delete_v1_owner_costing_ingredients_id_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DeleteV1OwnerCostingIngredientsIdResponse
_$DeleteV1OwnerCostingIngredientsIdResponseFromJson(
  Map<String, dynamic> json,
) => DeleteV1OwnerCostingIngredientsIdResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data123.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$DeleteV1OwnerCostingIngredientsIdResponseToJson(
  DeleteV1OwnerCostingIngredientsIdResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

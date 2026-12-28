// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'delete_v1_owner_costing_recipes_target_id_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DeleteV1OwnerCostingRecipesTargetIdResponse
_$DeleteV1OwnerCostingRecipesTargetIdResponseFromJson(
  Map<String, dynamic> json,
) => DeleteV1OwnerCostingRecipesTargetIdResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data136.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$DeleteV1OwnerCostingRecipesTargetIdResponseToJson(
  DeleteV1OwnerCostingRecipesTargetIdResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

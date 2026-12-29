// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_costing_targets_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerCostingTargetsResponse _$GetV1OwnerCostingTargetsResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerCostingTargetsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data135.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerCostingTargetsResponseToJson(
  GetV1OwnerCostingTargetsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

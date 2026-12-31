// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_costing_menu_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerCostingMenuResponse _$GetV1OwnerCostingMenuResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerCostingMenuResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data145.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerCostingMenuResponseToJson(
  GetV1OwnerCostingMenuResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

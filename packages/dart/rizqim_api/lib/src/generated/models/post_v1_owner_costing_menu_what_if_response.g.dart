// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_costing_menu_what_if_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerCostingMenuWhatIfResponse
_$PostV1OwnerCostingMenuWhatIfResponseFromJson(Map<String, dynamic> json) =>
    PostV1OwnerCostingMenuWhatIfResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data164.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1OwnerCostingMenuWhatIfResponseToJson(
  PostV1OwnerCostingMenuWhatIfResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_agents_places_uuid_test_order_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1AgentsPlacesUuidTestOrderResponse
_$PostV1AgentsPlacesUuidTestOrderResponseFromJson(Map<String, dynamic> json) =>
    PostV1AgentsPlacesUuidTestOrderResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data15.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1AgentsPlacesUuidTestOrderResponseToJson(
  PostV1AgentsPlacesUuidTestOrderResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

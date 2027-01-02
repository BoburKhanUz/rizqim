// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_agents_places_uuid_give_up_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1AgentsPlacesUuidGiveUpResponse
_$PostV1AgentsPlacesUuidGiveUpResponseFromJson(Map<String, dynamic> json) =>
    PostV1AgentsPlacesUuidGiveUpResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data10.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1AgentsPlacesUuidGiveUpResponseToJson(
  PostV1AgentsPlacesUuidGiveUpResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

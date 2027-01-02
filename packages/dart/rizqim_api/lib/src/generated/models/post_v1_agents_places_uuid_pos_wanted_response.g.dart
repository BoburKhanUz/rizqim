// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_agents_places_uuid_pos_wanted_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1AgentsPlacesUuidPosWantedResponse
_$PostV1AgentsPlacesUuidPosWantedResponseFromJson(Map<String, dynamic> json) =>
    PostV1AgentsPlacesUuidPosWantedResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data13.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1AgentsPlacesUuidPosWantedResponseToJson(
  PostV1AgentsPlacesUuidPosWantedResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_agents_places_uuid_submit_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1AgentsPlacesUuidSubmitResponse
_$PostV1AgentsPlacesUuidSubmitResponseFromJson(Map<String, dynamic> json) =>
    PostV1AgentsPlacesUuidSubmitResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data14.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1AgentsPlacesUuidSubmitResponseToJson(
  PostV1AgentsPlacesUuidSubmitResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_agents_places_uuid_contacted_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1AgentsPlacesUuidContactedResponse
_$PostV1AgentsPlacesUuidContactedResponseFromJson(Map<String, dynamic> json) =>
    PostV1AgentsPlacesUuidContactedResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data9.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1AgentsPlacesUuidContactedResponseToJson(
  PostV1AgentsPlacesUuidContactedResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

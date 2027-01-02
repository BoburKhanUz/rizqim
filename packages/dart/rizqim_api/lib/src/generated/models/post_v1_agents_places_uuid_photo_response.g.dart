// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_agents_places_uuid_photo_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1AgentsPlacesUuidPhotoResponse
_$PostV1AgentsPlacesUuidPhotoResponseFromJson(Map<String, dynamic> json) =>
    PostV1AgentsPlacesUuidPhotoResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data12.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1AgentsPlacesUuidPhotoResponseToJson(
  PostV1AgentsPlacesUuidPhotoResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

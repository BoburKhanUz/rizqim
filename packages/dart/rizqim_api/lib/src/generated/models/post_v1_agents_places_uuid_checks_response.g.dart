// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_agents_places_uuid_checks_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1AgentsPlacesUuidChecksResponse
_$PostV1AgentsPlacesUuidChecksResponseFromJson(Map<String, dynamic> json) =>
    PostV1AgentsPlacesUuidChecksResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data6.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1AgentsPlacesUuidChecksResponseToJson(
  PostV1AgentsPlacesUuidChecksResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

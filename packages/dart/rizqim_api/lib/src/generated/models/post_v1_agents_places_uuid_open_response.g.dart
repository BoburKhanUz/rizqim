// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_agents_places_uuid_open_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1AgentsPlacesUuidOpenResponse _$PostV1AgentsPlacesUuidOpenResponseFromJson(
  Map<String, dynamic> json,
) => PostV1AgentsPlacesUuidOpenResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data11.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1AgentsPlacesUuidOpenResponseToJson(
  PostV1AgentsPlacesUuidOpenResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

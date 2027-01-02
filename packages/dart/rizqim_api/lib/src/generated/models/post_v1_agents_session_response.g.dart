// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_agents_session_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1AgentsSessionResponse _$PostV1AgentsSessionResponseFromJson(
  Map<String, dynamic> json,
) => PostV1AgentsSessionResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data16.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1AgentsSessionResponseToJson(
  PostV1AgentsSessionResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

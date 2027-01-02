// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_agents_me_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1AgentsMeResponse _$GetV1AgentsMeResponseFromJson(
  Map<String, dynamic> json,
) => GetV1AgentsMeResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data2.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1AgentsMeResponseToJson(
  GetV1AgentsMeResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_agents_today_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1AgentsTodayResponse _$GetV1AgentsTodayResponseFromJson(
  Map<String, dynamic> json,
) => GetV1AgentsTodayResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data18.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1AgentsTodayResponseToJson(
  GetV1AgentsTodayResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

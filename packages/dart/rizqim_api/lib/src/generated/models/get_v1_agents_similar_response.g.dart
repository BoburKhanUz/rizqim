// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_agents_similar_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1AgentsSimilarResponse _$GetV1AgentsSimilarResponseFromJson(
  Map<String, dynamic> json,
) => GetV1AgentsSimilarResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data17.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1AgentsSimilarResponseToJson(
  GetV1AgentsSimilarResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

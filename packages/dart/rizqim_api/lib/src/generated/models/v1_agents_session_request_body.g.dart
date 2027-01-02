// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_agents_session_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1AgentsSessionRequestBody _$V1AgentsSessionRequestBodyFromJson(
  Map<String, dynamic> json,
) => V1AgentsSessionRequestBody(
  initData: json['init_data'] as String,
  accept: json['accept'] as String?,
);

Map<String, dynamic> _$V1AgentsSessionRequestBodyToJson(
  V1AgentsSessionRequestBody instance,
) => <String, dynamic>{
  'init_data': instance.initData,
  'accept': instance.accept,
};

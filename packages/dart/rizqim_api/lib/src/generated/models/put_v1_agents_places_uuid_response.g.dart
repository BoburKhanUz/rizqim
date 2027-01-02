// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'put_v1_agents_places_uuid_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PutV1AgentsPlacesUuidResponse _$PutV1AgentsPlacesUuidResponseFromJson(
  Map<String, dynamic> json,
) => PutV1AgentsPlacesUuidResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data5.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PutV1AgentsPlacesUuidResponseToJson(
  PutV1AgentsPlacesUuidResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

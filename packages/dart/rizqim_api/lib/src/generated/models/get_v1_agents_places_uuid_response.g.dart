// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_agents_places_uuid_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1AgentsPlacesUuidResponse _$GetV1AgentsPlacesUuidResponseFromJson(
  Map<String, dynamic> json,
) => GetV1AgentsPlacesUuidResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data4.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1AgentsPlacesUuidResponseToJson(
  GetV1AgentsPlacesUuidResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_agents_places_uuid_consent_send_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1AgentsPlacesUuidConsentSendResponse
_$PostV1AgentsPlacesUuidConsentSendResponseFromJson(
  Map<String, dynamic> json,
) => PostV1AgentsPlacesUuidConsentSendResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data8.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1AgentsPlacesUuidConsentSendResponseToJson(
  PostV1AgentsPlacesUuidConsentSendResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

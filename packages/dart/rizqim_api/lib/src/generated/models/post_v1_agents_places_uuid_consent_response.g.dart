// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_agents_places_uuid_consent_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1AgentsPlacesUuidConsentResponse
_$PostV1AgentsPlacesUuidConsentResponseFromJson(Map<String, dynamic> json) =>
    PostV1AgentsPlacesUuidConsentResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data7.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1AgentsPlacesUuidConsentResponseToJson(
  PostV1AgentsPlacesUuidConsentResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};

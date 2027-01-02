// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_agents_places_uuid_consent_send_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1AgentsPlacesUuidConsentSendRequestBody
_$V1AgentsPlacesUuidConsentSendRequestBodyFromJson(Map<String, dynamic> json) =>
    V1AgentsPlacesUuidConsentSendRequestBody(
      channel: AgentConsentChannel.fromJson(json['channel'] as String),
    );

Map<String, dynamic> _$V1AgentsPlacesUuidConsentSendRequestBodyToJson(
  V1AgentsPlacesUuidConsentSendRequestBody instance,
) => <String, dynamic>{'channel': instance.channel};

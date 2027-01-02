// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'agent_consent_channel.dart';

part 'v1_agents_places_uuid_consent_send_request_body.g.dart';

@JsonSerializable()
class V1AgentsPlacesUuidConsentSendRequestBody {
  const V1AgentsPlacesUuidConsentSendRequestBody({required this.channel});

  factory V1AgentsPlacesUuidConsentSendRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1AgentsPlacesUuidConsentSendRequestBodyFromJson(json);

  final AgentConsentChannel channel;

  Map<String, Object?> toJson() =>
      _$V1AgentsPlacesUuidConsentSendRequestBodyToJson(this);
}

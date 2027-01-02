// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data8.dart';

part 'post_v1_agents_places_uuid_consent_send_response.g.dart';

@JsonSerializable()
class PostV1AgentsPlacesUuidConsentSendResponse {
  const PostV1AgentsPlacesUuidConsentSendResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1AgentsPlacesUuidConsentSendResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1AgentsPlacesUuidConsentSendResponseFromJson(json);

  final bool success;
  final String message;
  final Data8 data;

  Map<String, Object?> toJson() =>
      _$PostV1AgentsPlacesUuidConsentSendResponseToJson(this);
}

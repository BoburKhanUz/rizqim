// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data7.dart';

part 'post_v1_agents_places_uuid_consent_response.g.dart';

@JsonSerializable()
class PostV1AgentsPlacesUuidConsentResponse {
  const PostV1AgentsPlacesUuidConsentResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1AgentsPlacesUuidConsentResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1AgentsPlacesUuidConsentResponseFromJson(json);

  final bool success;
  final String message;
  final Data7 data;

  Map<String, Object?> toJson() =>
      _$PostV1AgentsPlacesUuidConsentResponseToJson(this);
}

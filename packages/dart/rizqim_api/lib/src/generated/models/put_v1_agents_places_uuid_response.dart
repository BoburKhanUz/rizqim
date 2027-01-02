// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data5.dart';

part 'put_v1_agents_places_uuid_response.g.dart';

@JsonSerializable()
class PutV1AgentsPlacesUuidResponse {
  const PutV1AgentsPlacesUuidResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PutV1AgentsPlacesUuidResponse.fromJson(Map<String, Object?> json) =>
      _$PutV1AgentsPlacesUuidResponseFromJson(json);

  final bool success;
  final String message;
  final Data5 data;

  Map<String, Object?> toJson() => _$PutV1AgentsPlacesUuidResponseToJson(this);
}

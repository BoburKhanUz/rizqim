// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data4.dart';

part 'get_v1_agents_places_uuid_response.g.dart';

@JsonSerializable()
class GetV1AgentsPlacesUuidResponse {
  const GetV1AgentsPlacesUuidResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1AgentsPlacesUuidResponse.fromJson(Map<String, Object?> json) =>
      _$GetV1AgentsPlacesUuidResponseFromJson(json);

  final bool success;
  final String message;
  final Data4 data;

  Map<String, Object?> toJson() => _$GetV1AgentsPlacesUuidResponseToJson(this);
}

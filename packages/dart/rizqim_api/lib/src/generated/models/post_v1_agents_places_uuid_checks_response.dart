// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data6.dart';

part 'post_v1_agents_places_uuid_checks_response.g.dart';

@JsonSerializable()
class PostV1AgentsPlacesUuidChecksResponse {
  const PostV1AgentsPlacesUuidChecksResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1AgentsPlacesUuidChecksResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1AgentsPlacesUuidChecksResponseFromJson(json);

  final bool success;
  final String message;
  final Data6 data;

  Map<String, Object?> toJson() =>
      _$PostV1AgentsPlacesUuidChecksResponseToJson(this);
}

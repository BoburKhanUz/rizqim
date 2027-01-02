// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data11.dart';

part 'post_v1_agents_places_uuid_open_response.g.dart';

@JsonSerializable()
class PostV1AgentsPlacesUuidOpenResponse {
  const PostV1AgentsPlacesUuidOpenResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1AgentsPlacesUuidOpenResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1AgentsPlacesUuidOpenResponseFromJson(json);

  final bool success;
  final String message;
  final Data11 data;

  Map<String, Object?> toJson() =>
      _$PostV1AgentsPlacesUuidOpenResponseToJson(this);
}

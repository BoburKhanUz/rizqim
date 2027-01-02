// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data14.dart';

part 'post_v1_agents_places_uuid_submit_response.g.dart';

@JsonSerializable()
class PostV1AgentsPlacesUuidSubmitResponse {
  const PostV1AgentsPlacesUuidSubmitResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1AgentsPlacesUuidSubmitResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1AgentsPlacesUuidSubmitResponseFromJson(json);

  final bool success;
  final String message;
  final Data14 data;

  Map<String, Object?> toJson() =>
      _$PostV1AgentsPlacesUuidSubmitResponseToJson(this);
}

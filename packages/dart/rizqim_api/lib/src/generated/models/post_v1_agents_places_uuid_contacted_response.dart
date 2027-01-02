// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data9.dart';

part 'post_v1_agents_places_uuid_contacted_response.g.dart';

@JsonSerializable()
class PostV1AgentsPlacesUuidContactedResponse {
  const PostV1AgentsPlacesUuidContactedResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1AgentsPlacesUuidContactedResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1AgentsPlacesUuidContactedResponseFromJson(json);

  final bool success;
  final String message;
  final Data9 data;

  Map<String, Object?> toJson() =>
      _$PostV1AgentsPlacesUuidContactedResponseToJson(this);
}

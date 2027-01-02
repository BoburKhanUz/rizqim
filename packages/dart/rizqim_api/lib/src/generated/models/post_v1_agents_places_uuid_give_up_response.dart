// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data10.dart';

part 'post_v1_agents_places_uuid_give_up_response.g.dart';

@JsonSerializable()
class PostV1AgentsPlacesUuidGiveUpResponse {
  const PostV1AgentsPlacesUuidGiveUpResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1AgentsPlacesUuidGiveUpResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1AgentsPlacesUuidGiveUpResponseFromJson(json);

  final bool success;
  final String message;
  final Data10 data;

  Map<String, Object?> toJson() =>
      _$PostV1AgentsPlacesUuidGiveUpResponseToJson(this);
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data12.dart';

part 'post_v1_agents_places_uuid_photo_response.g.dart';

@JsonSerializable()
class PostV1AgentsPlacesUuidPhotoResponse {
  const PostV1AgentsPlacesUuidPhotoResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1AgentsPlacesUuidPhotoResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1AgentsPlacesUuidPhotoResponseFromJson(json);

  final bool success;
  final String message;
  final Data12 data;

  Map<String, Object?> toJson() =>
      _$PostV1AgentsPlacesUuidPhotoResponseToJson(this);
}

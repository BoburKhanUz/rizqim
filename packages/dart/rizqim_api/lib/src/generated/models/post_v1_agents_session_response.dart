// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data16.dart';

part 'post_v1_agents_session_response.g.dart';

@JsonSerializable()
class PostV1AgentsSessionResponse {
  const PostV1AgentsSessionResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1AgentsSessionResponse.fromJson(Map<String, Object?> json) =>
      _$PostV1AgentsSessionResponseFromJson(json);

  final bool success;
  final String message;
  final Data16 data;

  Map<String, Object?> toJson() => _$PostV1AgentsSessionResponseToJson(this);
}

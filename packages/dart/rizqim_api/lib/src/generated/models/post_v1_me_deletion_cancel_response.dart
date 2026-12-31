// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data75.dart';

part 'post_v1_me_deletion_cancel_response.g.dart';

@JsonSerializable()
class PostV1MeDeletionCancelResponse {
  const PostV1MeDeletionCancelResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1MeDeletionCancelResponse.fromJson(Map<String, Object?> json) =>
      _$PostV1MeDeletionCancelResponseFromJson(json);

  final bool success;
  final String message;
  final Data75 data;

  Map<String, Object?> toJson() => _$PostV1MeDeletionCancelResponseToJson(this);
}

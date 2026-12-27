// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'post_v1_me_deletion_code_response.g.dart';

@JsonSerializable()
class PostV1MeDeletionCodeResponse {
  const PostV1MeDeletionCodeResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1MeDeletionCodeResponse.fromJson(Map<String, Object?> json) =>
      _$PostV1MeDeletionCodeResponseFromJson(json);

  final bool success;
  final String message;
  final List<String> data;

  Map<String, Object?> toJson() => _$PostV1MeDeletionCodeResponseToJson(this);
}

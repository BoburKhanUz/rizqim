// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data296.dart';

part 'post_v1_pos_client_errors_response.g.dart';

@JsonSerializable()
class PostV1PosClientErrorsResponse {
  const PostV1PosClientErrorsResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1PosClientErrorsResponse.fromJson(Map<String, Object?> json) =>
      _$PostV1PosClientErrorsResponseFromJson(json);

  final bool success;
  final String message;
  final Data296 data;

  Map<String, Object?> toJson() => _$PostV1PosClientErrorsResponseToJson(this);
}

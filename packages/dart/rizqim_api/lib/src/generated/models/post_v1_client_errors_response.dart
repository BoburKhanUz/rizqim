// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data15.dart';

part 'post_v1_client_errors_response.g.dart';

@JsonSerializable()
class PostV1ClientErrorsResponse {
  const PostV1ClientErrorsResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1ClientErrorsResponse.fromJson(Map<String, Object?> json) =>
      _$PostV1ClientErrorsResponseFromJson(json);

  final bool success;
  final String message;
  final Data15 data;

  Map<String, Object?> toJson() => _$PostV1ClientErrorsResponseToJson(this);
}

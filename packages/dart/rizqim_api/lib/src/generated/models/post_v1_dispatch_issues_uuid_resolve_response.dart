// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data56.dart';

part 'post_v1_dispatch_issues_uuid_resolve_response.g.dart';

@JsonSerializable()
class PostV1DispatchIssuesUuidResolveResponse {
  const PostV1DispatchIssuesUuidResolveResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1DispatchIssuesUuidResolveResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1DispatchIssuesUuidResolveResponseFromJson(json);

  final bool success;
  final String message;
  final Data56 data;

  Map<String, Object?> toJson() =>
      _$PostV1DispatchIssuesUuidResolveResponseToJson(this);
}

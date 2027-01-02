// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data231.dart';

part 'post_v1_owner_menu_imports_id_apply_response.g.dart';

@JsonSerializable()
class PostV1OwnerMenuImportsIdApplyResponse {
  const PostV1OwnerMenuImportsIdApplyResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1OwnerMenuImportsIdApplyResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1OwnerMenuImportsIdApplyResponseFromJson(json);

  final bool success;
  final String message;
  final Data231 data;

  Map<String, Object?> toJson() =>
      _$PostV1OwnerMenuImportsIdApplyResponseToJson(this);
}

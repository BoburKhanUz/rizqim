// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data104.dart';

part 'post_v1_owner_batches_id_reopen_response.g.dart';

@JsonSerializable()
class PostV1OwnerBatchesIdReopenResponse {
  const PostV1OwnerBatchesIdReopenResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1OwnerBatchesIdReopenResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1OwnerBatchesIdReopenResponseFromJson(json);

  final bool success;
  final String message;
  final Data104 data;

  Map<String, Object?> toJson() =>
      _$PostV1OwnerBatchesIdReopenResponseToJson(this);
}

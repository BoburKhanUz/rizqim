// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data45.dart';

part 'post_v1_courier_sync_response.g.dart';

@JsonSerializable()
class PostV1CourierSyncResponse {
  const PostV1CourierSyncResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1CourierSyncResponse.fromJson(Map<String, Object?> json) =>
      _$PostV1CourierSyncResponseFromJson(json);

  final bool success;
  final String message;
  final Data45 data;

  Map<String, Object?> toJson() => _$PostV1CourierSyncResponseToJson(this);
}

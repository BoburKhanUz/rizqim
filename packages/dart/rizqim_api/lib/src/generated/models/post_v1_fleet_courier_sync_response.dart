// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data69.dart';

part 'post_v1_fleet_courier_sync_response.g.dart';

@JsonSerializable()
class PostV1FleetCourierSyncResponse {
  const PostV1FleetCourierSyncResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1FleetCourierSyncResponse.fromJson(Map<String, Object?> json) =>
      _$PostV1FleetCourierSyncResponseFromJson(json);

  final bool success;
  final String message;
  final Data69 data;

  Map<String, Object?> toJson() => _$PostV1FleetCourierSyncResponseToJson(this);
}

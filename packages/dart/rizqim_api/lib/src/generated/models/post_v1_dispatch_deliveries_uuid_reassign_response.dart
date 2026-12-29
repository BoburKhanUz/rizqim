// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data48.dart';

part 'post_v1_dispatch_deliveries_uuid_reassign_response.g.dart';

@JsonSerializable()
class PostV1DispatchDeliveriesUuidReassignResponse {
  const PostV1DispatchDeliveriesUuidReassignResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1DispatchDeliveriesUuidReassignResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1DispatchDeliveriesUuidReassignResponseFromJson(json);

  final bool success;
  final String message;
  final Data48 data;

  Map<String, Object?> toJson() =>
      _$PostV1DispatchDeliveriesUuidReassignResponseToJson(this);
}

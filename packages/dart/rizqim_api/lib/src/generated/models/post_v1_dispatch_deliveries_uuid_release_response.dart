// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data68.dart';

part 'post_v1_dispatch_deliveries_uuid_release_response.g.dart';

@JsonSerializable()
class PostV1DispatchDeliveriesUuidReleaseResponse {
  const PostV1DispatchDeliveriesUuidReleaseResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1DispatchDeliveriesUuidReleaseResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1DispatchDeliveriesUuidReleaseResponseFromJson(json);

  final bool success;
  final String message;
  final Data68 data;

  Map<String, Object?> toJson() =>
      _$PostV1DispatchDeliveriesUuidReleaseResponseToJson(this);
}

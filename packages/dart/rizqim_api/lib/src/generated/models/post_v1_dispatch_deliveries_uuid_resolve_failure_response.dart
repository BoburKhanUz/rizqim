// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data69.dart';

part 'post_v1_dispatch_deliveries_uuid_resolve_failure_response.g.dart';

@JsonSerializable()
class PostV1DispatchDeliveriesUuidResolveFailureResponse {
  const PostV1DispatchDeliveriesUuidResolveFailureResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1DispatchDeliveriesUuidResolveFailureResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1DispatchDeliveriesUuidResolveFailureResponseFromJson(json);

  final bool success;
  final String message;
  final Data69 data;

  Map<String, Object?> toJson() =>
      _$PostV1DispatchDeliveriesUuidResolveFailureResponseToJson(this);
}

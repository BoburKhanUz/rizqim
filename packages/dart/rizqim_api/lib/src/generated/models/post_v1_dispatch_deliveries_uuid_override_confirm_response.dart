// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data36.dart';

part 'post_v1_dispatch_deliveries_uuid_override_confirm_response.g.dart';

@JsonSerializable()
class PostV1DispatchDeliveriesUuidOverrideConfirmResponse {
  const PostV1DispatchDeliveriesUuidOverrideConfirmResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1DispatchDeliveriesUuidOverrideConfirmResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1DispatchDeliveriesUuidOverrideConfirmResponseFromJson(json);

  final bool success;
  final String message;
  final Data36 data;

  Map<String, Object?> toJson() =>
      _$PostV1DispatchDeliveriesUuidOverrideConfirmResponseToJson(this);
}

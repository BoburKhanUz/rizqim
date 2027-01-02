// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data70.dart';

part 'post_v1_dispatch_deliveries_uuid_returned_response.g.dart';

@JsonSerializable()
class PostV1DispatchDeliveriesUuidReturnedResponse {
  const PostV1DispatchDeliveriesUuidReturnedResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1DispatchDeliveriesUuidReturnedResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1DispatchDeliveriesUuidReturnedResponseFromJson(json);

  final bool success;
  final String message;
  final Data70 data;

  Map<String, Object?> toJson() =>
      _$PostV1DispatchDeliveriesUuidReturnedResponseToJson(this);
}

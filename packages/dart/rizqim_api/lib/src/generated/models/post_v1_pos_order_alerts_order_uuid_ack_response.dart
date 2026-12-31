// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data466.dart';

part 'post_v1_pos_order_alerts_order_uuid_ack_response.g.dart';

@JsonSerializable()
class PostV1PosOrderAlertsOrderUuidAckResponse {
  const PostV1PosOrderAlertsOrderUuidAckResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1PosOrderAlertsOrderUuidAckResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1PosOrderAlertsOrderUuidAckResponseFromJson(json);

  final bool success;
  final String message;
  final Data466 data;

  Map<String, Object?> toJson() =>
      _$PostV1PosOrderAlertsOrderUuidAckResponseToJson(this);
}

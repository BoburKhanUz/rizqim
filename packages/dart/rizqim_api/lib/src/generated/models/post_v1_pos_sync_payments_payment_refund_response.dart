// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data510.dart';

part 'post_v1_pos_sync_payments_payment_refund_response.g.dart';

@JsonSerializable()
class PostV1PosSyncPaymentsPaymentRefundResponse {
  const PostV1PosSyncPaymentsPaymentRefundResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1PosSyncPaymentsPaymentRefundResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1PosSyncPaymentsPaymentRefundResponseFromJson(json);

  final bool success;
  final String message;
  final Data510 data;

  Map<String, Object?> toJson() =>
      _$PostV1PosSyncPaymentsPaymentRefundResponseToJson(this);
}

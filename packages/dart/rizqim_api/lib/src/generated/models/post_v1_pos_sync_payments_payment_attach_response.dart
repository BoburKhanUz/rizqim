// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data498.dart';

part 'post_v1_pos_sync_payments_payment_attach_response.g.dart';

@JsonSerializable()
class PostV1PosSyncPaymentsPaymentAttachResponse {
  const PostV1PosSyncPaymentsPaymentAttachResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1PosSyncPaymentsPaymentAttachResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1PosSyncPaymentsPaymentAttachResponseFromJson(json);

  final bool success;
  final String message;
  final Data498 data;

  Map<String, Object?> toJson() =>
      _$PostV1PosSyncPaymentsPaymentAttachResponseToJson(this);
}

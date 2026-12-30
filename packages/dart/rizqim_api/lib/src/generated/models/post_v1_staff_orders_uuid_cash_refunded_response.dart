// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data532.dart';

part 'post_v1_staff_orders_uuid_cash_refunded_response.g.dart';

@JsonSerializable()
class PostV1StaffOrdersUuidCashRefundedResponse {
  const PostV1StaffOrdersUuidCashRefundedResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1StaffOrdersUuidCashRefundedResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1StaffOrdersUuidCashRefundedResponseFromJson(json);

  final bool success;
  final String message;
  final Data532 data;

  Map<String, Object?> toJson() =>
      _$PostV1StaffOrdersUuidCashRefundedResponseToJson(this);
}

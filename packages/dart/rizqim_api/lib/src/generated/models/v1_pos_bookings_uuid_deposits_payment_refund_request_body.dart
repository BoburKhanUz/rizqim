// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'v1_pos_bookings_uuid_deposits_payment_refund_request_body.g.dart';

@JsonSerializable()
class V1PosBookingsUuidDepositsPaymentRefundRequestBody {
  const V1PosBookingsUuidDepositsPaymentRefundRequestBody({
    required this.reason,
    this.approvalToken,
    this.cashShortOk,
  });

  factory V1PosBookingsUuidDepositsPaymentRefundRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1PosBookingsUuidDepositsPaymentRefundRequestBodyFromJson(json);

  final String reason;
  @JsonKey(name: 'approval_token')
  final String? approvalToken;
  @JsonKey(name: 'cash_short_ok')
  final bool? cashShortOk;

  Map<String, Object?> toJson() =>
      _$V1PosBookingsUuidDepositsPaymentRefundRequestBodyToJson(this);
}

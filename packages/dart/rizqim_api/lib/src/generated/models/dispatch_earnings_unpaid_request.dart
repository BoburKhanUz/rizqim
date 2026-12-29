// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'dispatch_earnings_unpaid_request.g.dart';

/// POST /dispatch/earnings/{courier_id}/unpaid: a "paid" mark was a mistake.
@JsonSerializable()
class DispatchEarningsUnpaidRequest {
  const DispatchEarningsUnpaidRequest({
    required this.paidAt,
    required this.amount,
    required this.reason,
  });

  factory DispatchEarningsUnpaidRequest.fromJson(Map<String, Object?> json) =>
      _$DispatchEarningsUnpaidRequestFromJson(json);

  /// Which mark: the `paid_at` of one of the courier's `payments` (GET /dispatch/earnings), as it was read
  @JsonKey(name: 'paid_at')
  final DateTime paidAt;

  /// The sum of that mark as the page showed it, a decimal string.
  final String amount;

  /// Why; kept in the audit log
  final String reason;

  Map<String, Object?> toJson() => _$DispatchEarningsUnpaidRequestToJson(this);
}

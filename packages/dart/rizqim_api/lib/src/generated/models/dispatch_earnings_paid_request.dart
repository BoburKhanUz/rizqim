// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'dispatch_earnings_paid_request.g.dart';

/// POST /dispatch/earnings/{courier_id}/paid: the store has paid the courier for the days.
@JsonSerializable()
class DispatchEarningsPaidRequest {
  const DispatchEarningsPaidRequest({
    required this.from,
    required this.to,
    required this.amount,
  });

  factory DispatchEarningsPaidRequest.fromJson(Map<String, Object?> json) =>
      _$DispatchEarningsPaidRequestFromJson(json);

  /// The first day that was paid (YYYY-MM-DD, the store's time zone)
  final DateTime from;

  /// The last one, included; at most 90 days after `from`
  final DateTime to;

  /// What was handed over: exactly the days' `unpaid` as the page showed it, a decimal string.
  final String amount;

  Map<String, Object?> toJson() => _$DispatchEarningsPaidRequestToJson(this);
}

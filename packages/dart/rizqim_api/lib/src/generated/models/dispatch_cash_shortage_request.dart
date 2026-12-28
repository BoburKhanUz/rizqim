// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'dispatch_cash_shortage_request.g.dart';

/// POST /dispatch/cash/{courier_id}/shortage (K2): the store writes a part of the courier's debt off.
@JsonSerializable()
class DispatchCashShortageRequest {
  const DispatchCashShortageRequest({
    required this.amount,
    required this.reason,
  });

  factory DispatchCashShortageRequest.fromJson(Map<String, Object?> json) =>
      _$DispatchCashShortageRequestFromJson(json);

  /// The part of the debt, a decimal string in whole so'm; with tiyin only the exact debt (the rest of an old price).
  final String amount;

  /// Kept as the note of the line. The audit log has the sums, not these words.
  final String reason;

  Map<String, Object?> toJson() => _$DispatchCashShortageRequestToJson(this);
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'dispatch_cash_limit_request.g.dart';

/// PUT /dispatch/cash/{courier_id}/limit (K2).
@JsonSerializable()
class DispatchCashLimitRequest {
  const DispatchCashLimitRequest({required this.cashLimit});

  factory DispatchCashLimitRequest.fromJson(Map<String, Object?> json) =>
      _$DispatchCashLimitRequestFromJson(json);

  /// The courier's own limit, a decimal string in whole so'm; null: the store's (`cash_limit` of the settings) again.
  @JsonKey(name: 'cash_limit')
  final String? cashLimit;

  Map<String, Object?> toJson() => _$DispatchCashLimitRequestToJson(this);
}

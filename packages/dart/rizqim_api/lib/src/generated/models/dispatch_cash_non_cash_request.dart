// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'dispatch_cash_non_cash_request.g.dart';

/// POST /dispatch/cash/{courier_id}/non-cash (K2): the customer paid this cash order by a transfer after all.
@JsonSerializable()
class DispatchCashNonCashRequest {
  const DispatchCashNonCashRequest({
    required this.orderUuid,
    required this.note,
  });

  factory DispatchCashNonCashRequest.fromJson(Map<String, Object?> json) =>
      _$DispatchCashNonCashRequestFromJson(json);

  /// A delivered cash order of this courier. Its whole cash is taken off their account.
  @JsonKey(name: 'order_uuid')
  final String orderUuid;

  /// How it was paid.
  final String note;

  Map<String, Object?> toJson() => _$DispatchCashNonCashRequestToJson(this);
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'order_alert_away_request.g.dart';

/// PUT /me/order-alert-away: "not at work" for so many minutes (the server's clock counts) or until a moment, or back at.
/// work. One of the two fields, never both.
@JsonSerializable()
class OrderAlertAwayRequest {
  const OrderAlertAwayRequest({this.minutes, this.until});

  factory OrderAlertAwayRequest.fromJson(Map<String, Object?> json) =>
      _$OrderAlertAwayRequestFromJson(json);

  /// From now, by the server's clock: right on a phone whose clock is wrong. At most 7 days. Not together with `until`.
  final int? minutes;

  /// ISO 8601 with a zone, in the future, at most 7 days ahead; null: back at work. One of `until` and `minutes` is required.
  final DateTime? until;

  Map<String, Object?> toJson() => _$OrderAlertAwayRequestToJson(this);
}

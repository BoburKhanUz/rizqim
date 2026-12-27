// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'fail_reason.dart';

part 'payload.g.dart';

@JsonSerializable()
class Payload {
  const Payload({
    this.code,
    this.cashCollected,
    this.reason,
    this.note,
    this.callAttempts,
    this.lat,
    this.lng,
    this.acc,
    this.far,
  });

  factory Payload.fromJson(Map<String, Object?> json) =>
      _$PayloadFromJson(json);

  /// delivered, code mode: the customer's code. Missing: refused online (`confirmation_required`), applied and marked `disputed` when `offline`.
  final String? code;

  /// delivered: the courier took the cash (must be true for a cash order).
  @JsonKey(name: 'cash_collected')
  final bool? cashCollected;

  /// failed.
  ///
  /// | |.
  /// |---|.
  /// | `absent` <br/> Nobody there, or the phone is not answered: after fail_wait_s at the door |.
  /// | `refused` <br/> The customer refused the order |.
  /// | `wrong_address` <br/> The address is wrong or cannot be found: also straight from picked_up, without the wait |.
  final FailReason? reason;
  final String? note;

  /// failed: how many times the courier called the customer.
  @JsonKey(name: 'call_attempts')
  final int? callAttempts;

  /// A point is both: lat and lng, or neither.
  final num? lat;
  final num? lng;

  /// Accuracy of the point, metres.
  final num? acc;

  /// arrived: the courier confirmed "I am there" although the phone was far from the address.
  final bool? far;

  Map<String, Object?> toJson() => _$PayloadToJson(this);
}

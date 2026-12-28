// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 7 (5.1): why a courier's shift ended (courier_shifts.end_reason).
/// | |.
/// |---|.
/// | `manual` <br/> The courier ended it |.
/// | `forced` <br/> Staff ended it (POST /dispatch/couriers/{id}/shift/end) |.
/// | `stale` <br/> No signal for 30 minutes (stores with tracking only; K3) |.
/// | `max` <br/> 16 hours |.
/// | `signed_out` <br/> Blocked, device revoked or the flag switched off |.
@JsonEnum()
enum CourierShiftEndReason {
  @JsonValue('manual')
  manual('manual'),
  @JsonValue('forced')
  forced('forced'),
  @JsonValue('stale')
  stale('stale'),
  @JsonValue('max')
  max('max'),
  @JsonValue('signed_out')
  signedOut('signed_out'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const CourierShiftEndReason(this.json);

  factory CourierShiftEndReason.fromJson(String json) =>
      values.firstWhere((e) => e.json == json, orElse: () => $unknown);

  final String? json;
  String toJson() {
    final value = json;
    if (value == null) {
      throw StateError(
        'Cannot convert enum value with null JSON representation to String. '
        'This usually happens for \$unknown or @JsonValue(null) entries.',
      );
    }
    return value as String;
  }

  @override
  String toString() => json?.toString() ?? super.toString();

  /// Returns all defined enum values excluding the $unknown value.
  static List<CourierShiftEndReason> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 8 (partner/mobile/ALERT_NOTES.md): whose clock `received_at` of a receipt is.
/// | |.
/// |---|.
/// | `corrected` <br/> The server's time, worked out by the phone from an answer's `server_time`: good for the delay of a ring |.
/// | `phone` <br/> The phone's own wall clock: kept, never used for a delay |.
@JsonEnum()
enum OrderAlertClock {
  @JsonValue('corrected')
  corrected('corrected'),
  @JsonValue('phone')
  phone('phone'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const OrderAlertClock(this.json);

  factory OrderAlertClock.fromJson(String json) =>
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
  static List<OrderAlertClock> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

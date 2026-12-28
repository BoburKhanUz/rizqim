// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 8 (4.5): the priority a push had when the phone got it. FCM may lower HIGH to normal: such a ring comes late.
///
@JsonEnum()
enum OrderAlertPriority {
  @JsonValue('high')
  high('high'),
  @JsonValue('normal')
  normal('normal'),
  @JsonValue('unknown')
  unknown('unknown'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const OrderAlertPriority(this.json);

  factory OrderAlertPriority.fromJson(String json) =>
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
  static List<OrderAlertPriority> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

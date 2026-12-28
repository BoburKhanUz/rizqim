// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 7 (Z4, Q2): what confirms a hand-over (courier_settings.confirmation, copied to deliveries.confirm_mode).
/// | |.
/// |---|.
/// | `none` <br/> The button is enough; the point of the hand-over is recorded |.
/// | `code` <br/> The customer's 4-digit code |.
@JsonEnum()
enum ConfirmationMode {
  @JsonValue('none')
  none('none'),
  @JsonValue('code')
  code('code'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const ConfirmationMode(this.json);

  factory ConfirmationMode.fromJson(String json) =>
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
  static List<ConfirmationMode> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

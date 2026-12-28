// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 7 (5.2 move 8): why a delivery failed at the door (`settings.fail_reasons` of GET /courier/me, the `failed` op's payload, deliveries.fail_reason). The app holds the texts (uz/ru/en).
/// | |.
/// |---|.
/// | `absent` <br/> Nobody there, or the phone is not answered: after fail_wait_s at the door |.
/// | `refused` <br/> The customer refused the order |.
/// | `wrong_address` <br/> The address is wrong or cannot be found: also straight from picked_up, without the wait |.
@JsonEnum()
enum FailReason {
  @JsonValue('absent')
  absent('absent'),
  @JsonValue('refused')
  refused('refused'),
  @JsonValue('wrong_address')
  wrongAddress('wrong_address'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const FailReason(this.json);

  factory FailReason.fromJson(String json) =>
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
  static List<FailReason> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 8 (4.4, 5.3): order_alert_subscriptions.mode. No mode (null): the default of the role: a manager `ring`; an owner `escalation` when a manager of the same scope has the partner app, else `ring`.
/// | |.
/// |---|.
/// | `ring` <br/> From the first ring |.
/// | `escalation` <br/> From the second step (90 s without an answer) |.
/// | `off` <br/>  |.
@JsonEnum()
enum OrderAlertMode {
  @JsonValue('ring')
  ring('ring'),
  @JsonValue('escalation')
  escalation('escalation'),
  @JsonValue('off')
  off('off'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const OrderAlertMode(this.json);

  factory OrderAlertMode.fromJson(String json) =>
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
  static List<OrderAlertMode> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

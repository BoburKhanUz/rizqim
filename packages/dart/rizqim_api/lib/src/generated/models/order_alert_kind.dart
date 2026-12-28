// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 8 (docs/PHASE8_PLAN.md 4.3): order_alerts.kind, what the alert asks for.
/// | |.
/// |---|.
/// | `accept` <br/> The order waits for "accept" or "reject" (cash, keshbek): only that decision answers it, never POST .../ack |.
/// | `seen` <br/> Paid online and accepted by the system: somebody must see it ("Ko'rdim") |.
@JsonEnum()
enum OrderAlertKind {
  @JsonValue('accept')
  accept('accept'),
  @JsonValue('seen')
  seen('seen'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const OrderAlertKind(this.json);

  factory OrderAlertKind.fromJson(String json) =>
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
  static List<OrderAlertKind> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 8 (4.3): order_alerts.ack_reason, what the answer was.
/// | |.
/// |---|.
/// | `accepted` <br/> kind `accept` only |.
/// | `rejected` <br/>  |.
/// | `seen` <br/> kind `seen` only: "Ko'rdim", or a person moved the order on |.
@JsonEnum()
enum OrderAlertAckReason {
  @JsonValue('accepted')
  accepted('accepted'),
  @JsonValue('rejected')
  rejected('rejected'),
  @JsonValue('seen')
  seen('seen'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const OrderAlertAckReason(this.json);

  factory OrderAlertAckReason.fromJson(String json) =>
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
  static List<OrderAlertAckReason> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

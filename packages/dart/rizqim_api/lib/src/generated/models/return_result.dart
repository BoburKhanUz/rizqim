// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 7 (5.2 move 12, 5.4): what became of the food that came back (POST /dispatch/deliveries/{uuid}/returned).
/// | |.
/// |---|.
/// | `received` <br/> The store took it back |.
/// | `lost` <br/> It did not come back: the courier owes its price (courier_cash.manage; K2) |.
@JsonEnum()
enum ReturnResult {
  @JsonValue('received')
  received('received'),
  @JsonValue('lost')
  lost('lost'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const ReturnResult(this.json);

  factory ReturnResult.fromJson(String json) =>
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
  static List<ReturnResult> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

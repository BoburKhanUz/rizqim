// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 7 (5.2 moves 9 and 11): what staff decide about a failed delivery (POST /dispatch/deliveries/{uuid}/resolve-failure).
/// | |.
/// |---|.
/// | `retry` <br/> Send the courier again: back to picked_up |.
/// | `cancel` <br/> Cancel the order (orders.cancel); the food comes back to the store |.
@JsonEnum()
enum FailureDecision {
  @JsonValue('retry')
  retry('retry'),
  @JsonValue('cancel')
  cancel('cancel'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const FailureDecision(this.json);

  factory FailureDecision.fromJson(String json) =>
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
  static List<FailureDecision> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

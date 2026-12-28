// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 7 (docs/PHASE7_PLAN.md 5.2): the state of a `deliveries` row. orders.status keeps its own vocabulary; the table of 5.2 maps one to the other. `delivered` and `canceled` are final; a `released` row is reused by the next assignment of its order. (`at_store` is reserved for 7B and is not a state of 7A.).
///
@JsonEnum()
enum DeliveryState {
  @JsonValue('offered')
  offered('offered'),
  @JsonValue('accepted')
  accepted('accepted'),
  @JsonValue('picked_up')
  pickedUp('picked_up'),
  @JsonValue('at_customer')
  atCustomer('at_customer'),
  @JsonValue('failed')
  failed('failed'),
  @JsonValue('delivered')
  delivered('delivered'),
  @JsonValue('canceled')
  canceled('canceled'),
  @JsonValue('released')
  released('released'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const DeliveryState(this.json);

  factory DeliveryState.fromJson(String json) =>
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
  static List<DeliveryState> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

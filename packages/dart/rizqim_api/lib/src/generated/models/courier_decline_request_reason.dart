// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// One of `settings.decline_reasons` of GET /courier/me.
@JsonEnum()
enum CourierDeclineRequestReason {
  @JsonValue('too_far')
  tooFar('too_far'),
  @JsonValue('too_many_orders')
  tooManyOrders('too_many_orders'),
  @JsonValue('vehicle_problem')
  vehicleProblem('vehicle_problem'),
  @JsonValue('personal')
  personal('personal'),
  @JsonValue('other')
  other('other'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const CourierDeclineRequestReason(this.json);

  factory CourierDeclineRequestReason.fromJson(String json) =>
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
  static List<CourierDeclineRequestReason> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

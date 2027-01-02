// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// What a place still needs before it can be sent to the office, in the order of the app's own steps.
///
@JsonEnum()
enum AgentPlaceMissing {
  @JsonValue('point')
  point('point'),
  @JsonValue('address')
  address('address'),
  @JsonValue('district')
  district('district'),
  @JsonValue('photo')
  photo('photo'),
  @JsonValue('consent')
  consent('consent'),
  @JsonValue('dishes')
  dishes('dishes'),
  @JsonValue('dish_price')
  dishPrice('dish_price'),
  @JsonValue('dish_category')
  dishCategory('dish_category'),
  @JsonValue('delivery')
  delivery('delivery'),
  @JsonValue('hours')
  hours('hours'),
  @JsonValue('way')
  way('way'),
  @JsonValue('staff')
  staff('staff'),
  @JsonValue('staff_phone')
  staffPhone('staff_phone'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const AgentPlaceMissing(this.json);

  factory AgentPlaceMissing.fromJson(String json) =>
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
  static List<AgentPlaceMissing> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

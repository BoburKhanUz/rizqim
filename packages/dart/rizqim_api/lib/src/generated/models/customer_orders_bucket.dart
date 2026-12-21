// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// T4 steps 14-15 (T4 design 5): how many delivered orders a customer has — the buckets of the customer histogram, the same for the store's and the platform's report. The case values are the labels the screens show.
///
@JsonEnum()
enum CustomerOrdersBucket {
  @JsonValue('1')
  value1('1'),
  @JsonValue('2')
  value2('2'),
  @JsonValue('3-4')
  value34('3-4'),
  @JsonValue('5-9')
  value59('5-9'),
  @JsonValue('10+')
  value10('10+'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const CustomerOrdersBucket(this.json);

  factory CustomerOrdersBucket.fromJson(String json) =>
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
  static List<CustomerOrdersBucket> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

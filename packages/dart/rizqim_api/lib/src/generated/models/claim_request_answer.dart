// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// `mine`: sign in to the existing account. `not_mine`: a new, empty account for this phone.
@JsonEnum()
enum ClaimRequestAnswer {
  @JsonValue('mine')
  mine('mine'),
  @JsonValue('not_mine')
  notMine('not_mine'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const ClaimRequestAnswer(this.json);

  factory ClaimRequestAnswer.fromJson(String json) =>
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
  static List<ClaimRequestAnswer> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

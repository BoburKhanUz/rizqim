// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Which way the day went against the day it is compared with.
/// | |.
/// |---|.
/// | `up` <br/>  |.
/// | `down` <br/>  |.
/// | `same` <br/> Almost the same (Difference::SAME_PERCENT, SAME_AMOUNT): no reasons are looked for |.
/// | `none` <br/> Nothing to compare: the day is not finished, sold nothing, or no earlier day sold anything |.
@JsonEnum()
enum StoryDirection {
  @JsonValue('up')
  up('up'),
  @JsonValue('down')
  down('down'),
  @JsonValue('same')
  same('same'),
  @JsonValue('none')
  none('none'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const StoryDirection(this.json);

  factory StoryDirection.fromJson(String json) =>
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
  static List<StoryDirection> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

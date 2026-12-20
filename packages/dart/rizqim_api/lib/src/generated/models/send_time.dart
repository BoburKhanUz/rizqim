// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

@JsonEnum()
enum SendTime {
  @JsonValue('20:00')
  value2000('20:00'),
  @JsonValue('20:30')
  value2030('20:30'),
  @JsonValue('21:00')
  value2100('21:00'),
  @JsonValue('21:30')
  value2130('21:30'),
  @JsonValue('22:00')
  value2200('22:00'),
  @JsonValue('22:30')
  value2230('22:30'),
  @JsonValue('23:00')
  value2300('23:00'),
  @JsonValue('23:30')
  value2330('23:30'),
  @JsonValue('00:00')
  value0000('00:00'),
  @JsonValue('00:30')
  value0030('00:30'),
  @JsonValue('01:00')
  value0100('01:00'),
  @JsonValue('01:30')
  value0130('01:30'),
  @JsonValue('02:00')
  value0200('02:00'),
  @JsonValue('02:30')
  value0230('02:30'),
  @JsonValue('03:00')
  value0300('03:00'),
  @JsonValue('03:30')
  value0330('03:30'),
  @JsonValue('04:00')
  value0400('04:00'),
  @JsonValue('04:30')
  value0430('04:30'),
  @JsonValue('05:00')
  value0500('05:00'),
  @JsonValue('05:30')
  value0530('05:30'),
  @JsonValue('06:00')
  value0600('06:00'),
  @JsonValue('06:30')
  value0630('06:30'),
  @JsonValue('07:00')
  value0700('07:00'),
  @JsonValue('07:30')
  value0730('07:30'),
  @JsonValue('08:00')
  value0800('08:00'),
  @JsonValue('08:30')
  value0830('08:30'),
  @JsonValue('09:00')
  value0900('09:00'),
  @JsonValue('09:30')
  value0930('09:30'),
  @JsonValue('10:00')
  value1000('10:00'),
  @JsonValue('10:30')
  value1030('10:30'),
  @JsonValue('11:00')
  value1100('11:00'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const SendTime(this.json);

  factory SendTime.fromJson(String json) =>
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
  static List<SendTime> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

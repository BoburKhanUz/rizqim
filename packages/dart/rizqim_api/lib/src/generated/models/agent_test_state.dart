// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// | |.
/// |---|.
/// | `none` <br/>  |.
/// | `waiting` <br/>  |.
/// | `passed` <br/>  |.
/// | `not_accepted` <br/> Nobody accepted it in time, or the staff refused it: another one may be sent |.
@JsonEnum()
enum AgentTestState {
  @JsonValue('none')
  none('none'),
  @JsonValue('waiting')
  waiting('waiting'),
  @JsonValue('passed')
  passed('passed'),
  @JsonValue('not_accepted')
  notAccepted('not_accepted'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const AgentTestState(this.json);

  factory AgentTestState.fromJson(String json) =>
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
  static List<AgentTestState> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

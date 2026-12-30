// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Whether a RIZQIM courier may work (fleet_couriers.state).
/// | |.
/// |---|.
/// | `new` <br/> Signed up, not looked at yet: signs in and reads their own state, nothing else |.
/// | `approved` <br/>  |.
/// | `blocked` <br/> Their tokens are dead and no sign-in opens a new one |.
@JsonEnum()
enum FleetCourierState {
  /// The name has been replaced because it contains a keyword. Original name: `new`.
  @JsonValue('new')
  valueNew('new'),
  @JsonValue('approved')
  approved('approved'),
  @JsonValue('blocked')
  blocked('blocked'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const FleetCourierState(this.json);

  factory FleetCourierState.fromJson(String json) =>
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
  static List<FleetCourierState> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

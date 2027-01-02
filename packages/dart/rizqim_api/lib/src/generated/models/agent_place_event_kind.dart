// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// What happened to a place (agent_place_events.kind): "Tarix" in the app.
///
@JsonEnum()
enum AgentPlaceEventKind {
  @JsonValue('created')
  created('created'),
  @JsonValue('consented')
  consented('consented'),
  @JsonValue('denied')
  denied('denied'),
  @JsonValue('submitted')
  submitted('submitted'),
  @JsonValue('returned')
  returned('returned'),
  @JsonValue('approved')
  approved('approved'),
  @JsonValue('test_passed')
  testPassed('test_passed'),
  @JsonValue('opened')
  opened('opened'),
  @JsonValue('moved')
  moved('moved'),
  @JsonValue('released')
  released('released'),
  @JsonValue('rejected')
  rejected('rejected'),
  @JsonValue('contacted')
  contacted('contacted'),
  @JsonValue('pos_wanted')
  posWanted('pos_wanted'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const AgentPlaceEventKind(this.json);

  factory AgentPlaceEventKind.fromJson(String json) =>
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
  static List<AgentPlaceEventKind> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

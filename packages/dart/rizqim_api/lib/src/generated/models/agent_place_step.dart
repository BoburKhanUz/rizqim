// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// How far a place an agent brings has got. Computed (App\Domain\Agents\Models\AgentPlace::step()), never stored.
/// | |.
/// |---|.
/// | `draft` <br/> Begun by the agent; the owner has not agreed yet |.
/// | `lead` <br/> An application from the site, given to the agent; the owner has not agreed yet |.
/// | `agreed` <br/> The owner gave the code |.
/// | `in_review` <br/> With RIZQIM's office |.
/// | `returned` <br/> The office sent it back with a reason |.
/// | `approved` <br/> The store is made and hidden; four checks are left |.
/// | `open` <br/>  |.
/// | `released` <br/>  |.
@JsonEnum()
enum AgentPlaceStep {
  @JsonValue('draft')
  draft('draft'),
  @JsonValue('lead')
  lead('lead'),
  @JsonValue('agreed')
  agreed('agreed'),
  @JsonValue('in_review')
  inReview('in_review'),
  @JsonValue('returned')
  returned('returned'),
  @JsonValue('approved')
  approved('approved'),
  @JsonValue('open')
  open('open'),
  @JsonValue('released')
  released('released'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const AgentPlaceStep(this.json);

  factory AgentPlaceStep.fromJson(String json) =>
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
  static List<AgentPlaceStep> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

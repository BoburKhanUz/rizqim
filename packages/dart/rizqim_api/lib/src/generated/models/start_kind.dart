// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Wave P, step 2 (docs/ANALYTICS_PLAN.md A.3, A.4): what an app_open's start_param was, kept as props.start_kind. The raw start_param never is (an invite token, a referrer's id, a store's uuid).
///
@JsonEnum()
enum StartKind {
  @JsonValue('none')
  none('none'),
  @JsonValue('campaign')
  campaign('campaign'),
  @JsonValue('referral')
  referral('referral'),
  @JsonValue('store')
  store('store'),
  @JsonValue('invite')
  invite('invite'),
  @JsonValue('unknown')
  unknown('unknown'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const StartKind(this.json);

  factory StartKind.fromJson(String json) =>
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
  static List<StartKind> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

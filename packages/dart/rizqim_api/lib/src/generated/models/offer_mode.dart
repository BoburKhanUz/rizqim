// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 7 (docs/PHASE7_PLAN.md Z3, Q1): courier_settings.offer_mode.
/// | |.
/// |---|.
/// | `assign` <br/> As before the app: the order is the courier's at once (no accept, no decline) |.
/// | `offer` <br/> The courier accepts within offer_timeout_s or the order goes on to the next one |.
@JsonEnum()
enum OfferMode {
  @JsonValue('assign')
  assign('assign'),
  @JsonValue('offer')
  offer('offer'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const OfferMode(this.json);

  factory OfferMode.fromJson(String json) =>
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
  static List<OfferMode> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

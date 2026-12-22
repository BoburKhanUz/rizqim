// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// A1: how a recipe version came to be (recipes.source).
///
@JsonEnum()
enum RecipeSource {
  @JsonValue('manual')
  manual('manual'),
  @JsonValue('copy')
  copy('copy'),
  @JsonValue('osh_calculator')
  oshCalculator('osh_calculator'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const RecipeSource(this.json);

  factory RecipeSource.fromJson(String json) =>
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
  static List<RecipeSource> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

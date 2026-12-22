// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// A1: what a recipe is written for (exactly one of the four target columns of `recipes` is set). - PRODUCT: the dish as a whole; serves every variant that has no recipe of its own, multiplied by the variant's   batch_consumption ("0.7 porsiya"). Also the qozon recipe (yield = what one qozon gives). - VARIANT: one variant (small / large) with its own recipe. - MODIFIER: one take of a modifier; the only target whose lines may be negative ("piyozsiz" takes 20 g away). - INGREDIENT: a prepared (semi-finished) ingredient; raw ingredients only.
///
@JsonEnum()
enum RecipeTarget {
  @JsonValue('product')
  product('product'),
  @JsonValue('variant')
  variant('variant'),
  @JsonValue('modifier')
  modifier('modifier'),
  @JsonValue('ingredient')
  ingredient('ingredient'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const RecipeTarget(this.json);

  factory RecipeTarget.fromJson(String json) =>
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
  static List<RecipeTarget> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

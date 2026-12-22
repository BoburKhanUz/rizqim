// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// A1 (tannarx kartasi): what an ingredient is (ingredients.kind). - RAW: bought; its price per base unit is the latest row of the price journal (ingredient_prices). - PREPARED: a semi-finished product made in the kitchen (sous, xamir); it has no price rows, its price per base unit   is the cost of its own recipe divided by the recipe's yield. Its recipe may name RAW ingredients only: exactly one   nesting level, so a cycle cannot be written.
///
@JsonEnum()
enum IngredientKind {
  @JsonValue('raw')
  raw('raw'),
  @JsonValue('prepared')
  prepared('prepared'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const IngredientKind(this.json);

  factory IngredientKind.fromJson(String json) =>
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
  static List<IngredientKind> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

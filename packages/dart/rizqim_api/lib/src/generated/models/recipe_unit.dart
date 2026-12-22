// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// A1: the unit a recipe line is typed in (recipe_lines.unit). The cook writes "150 g", the ingredient is bought and priced per its base unit (MenuUnit: kg, l, piece). A line converts only inside its family: g and kg to kg, ml and l to l, piece to piece. No density (g to ml) and no packs.
///
@JsonEnum()
enum RecipeUnit {
  @JsonValue('g')
  g('g'),
  @JsonValue('kg')
  kg('kg'),
  @JsonValue('ml')
  ml('ml'),
  @JsonValue('l')
  l('l'),
  @JsonValue('piece')
  piece('piece'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const RecipeUnit(this.json);

  factory RecipeUnit.fromJson(String json) =>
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
  static List<RecipeUnit> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}

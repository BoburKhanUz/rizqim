// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'menu_import_unit.dart';
import 'menu_price_doubt.dart';

part 'variants3.g.dart';

@JsonSerializable()
class Variants3 {
  const Variants3({
    required this.name,
    required this.unit,
    required this.price,
    required this.reason,
    required this.options,
  });

  factory Variants3.fromJson(Map<String, Object?> json) =>
      _$Variants3FromJson(json);

  final String? name;
  final MenuImportUnit unit;
  final int? price;
  final MenuPriceDoubt? reason;
  final List<int> options;

  Map<String, Object?> toJson() => _$Variants3ToJson(this);
}

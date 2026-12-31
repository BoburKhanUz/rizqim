// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'menu_import_unit.dart';
import 'menu_price_doubt.dart';

part 'variants5.g.dart';

@JsonSerializable()
class Variants5 {
  const Variants5({
    required this.name,
    required this.unit,
    required this.price,
    required this.reason,
    required this.options,
  });

  factory Variants5.fromJson(Map<String, Object?> json) =>
      _$Variants5FromJson(json);

  final String? name;
  final MenuImportUnit unit;
  final int? price;
  final MenuPriceDoubt? reason;
  final List<int> options;

  Map<String, Object?> toJson() => _$Variants5ToJson(this);
}

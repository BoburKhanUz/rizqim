// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'unit2.dart';

part 'items14.g.dart';

@JsonSerializable()
class Items14 {
  const Items14({
    required this.quantityPerPerson,
    this.productId,
    this.productVariantId,
    this.name,
    this.unit,
  });

  factory Items14.fromJson(Map<String, Object?> json) =>
      _$Items14FromJson(json);

  @JsonKey(name: 'product_id')
  final int? productId;
  @JsonKey(name: 'product_variant_id')
  final int? productVariantId;
  final String? name;
  @JsonKey(name: 'quantity_per_person')
  final num quantityPerPerson;
  final Unit2? unit;

  Map<String, Object?> toJson() => _$Items14ToJson(this);
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'prices5.g.dart';

@JsonSerializable()
class Prices5 {
  const Prices5({
    required this.variantId,
    required this.price,
    required this.was,
  });

  factory Prices5.fromJson(Map<String, Object?> json) =>
      _$Prices5FromJson(json);

  @JsonKey(name: 'variant_id')
  final int variantId;
  final num price;
  final int was;

  Map<String, Object?> toJson() => _$Prices5ToJson(this);
}

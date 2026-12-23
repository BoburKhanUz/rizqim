// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'batches5.g.dart';

@JsonSerializable()
class Batches5 {
  const Batches5({
    required this.id,
    required this.uuid,
    required this.productId,
    required this.productVariantId,
    required this.label,
    required this.quantityProduced,
    required this.quantityLeft,
    required this.startedAt,
  });

  factory Batches5.fromJson(Map<String, Object?> json) =>
      _$Batches5FromJson(json);

  final int id;
  final String uuid;
  @JsonKey(name: 'product_id')
  final int productId;
  @JsonKey(name: 'product_variant_id')
  final int? productVariantId;
  final String? label;
  @JsonKey(name: 'quantity_produced')
  final num? quantityProduced;
  @JsonKey(name: 'quantity_left')
  final num? quantityLeft;
  @JsonKey(name: 'started_at')
  final String startedAt;

  Map<String, Object?> toJson() => _$Batches5ToJson(this);
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'channel6.dart';

part 'prices8.g.dart';

@JsonSerializable()
class Prices8 {
  const Prices8({
    required this.channel,
    this.productVariantId,
    this.price,
    this.isHidden,
  });

  factory Prices8.fromJson(Map<String, Object?> json) =>
      _$Prices8FromJson(json);

  final Channel6 channel;
  @JsonKey(name: 'product_variant_id')
  final int? productVariantId;
  final num? price;
  @JsonKey(name: 'is_hidden')
  final bool? isHidden;

  Map<String, Object?> toJson() => _$Prices8ToJson(this);
}

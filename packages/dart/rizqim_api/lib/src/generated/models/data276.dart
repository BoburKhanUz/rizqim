// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'prices6.dart';

part 'data276.g.dart';

@JsonSerializable()
class Data276 {
  const Data276({required this.productId, required this.prices});

  factory Data276.fromJson(Map<String, Object?> json) =>
      _$Data276FromJson(json);

  @JsonKey(name: 'product_id')
  final int productId;
  final List<Prices6> prices;

  Map<String, Object?> toJson() => _$Data276ToJson(this);
}

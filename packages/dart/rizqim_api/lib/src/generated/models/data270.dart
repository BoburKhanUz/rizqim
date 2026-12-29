// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'prices6.dart';

part 'data270.g.dart';

@JsonSerializable()
class Data270 {
  const Data270({required this.productId, required this.prices});

  factory Data270.fromJson(Map<String, Object?> json) =>
      _$Data270FromJson(json);

  @JsonKey(name: 'product_id')
  final int productId;
  final List<Prices6> prices;

  Map<String, Object?> toJson() => _$Data270ToJson(this);
}

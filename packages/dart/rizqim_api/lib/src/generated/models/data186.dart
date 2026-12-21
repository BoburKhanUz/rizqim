// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'prices2.dart';

part 'data186.g.dart';

@JsonSerializable()
class Data186 {
  const Data186({required this.productId, required this.prices});

  factory Data186.fromJson(Map<String, Object?> json) =>
      _$Data186FromJson(json);

  @JsonKey(name: 'product_id')
  final int productId;
  final List<Prices2> prices;

  Map<String, Object?> toJson() => _$Data186ToJson(this);
}

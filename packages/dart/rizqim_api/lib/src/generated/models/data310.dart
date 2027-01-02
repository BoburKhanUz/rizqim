// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'prices6.dart';

part 'data310.g.dart';

@JsonSerializable()
class Data310 {
  const Data310({
    required this.productId,
    required this.channels,
    required this.prices,
  });

  factory Data310.fromJson(Map<String, Object?> json) =>
      _$Data310FromJson(json);

  @JsonKey(name: 'product_id')
  final int productId;
  final List<dynamic> channels;
  final List<Prices6> prices;

  Map<String, Object?> toJson() => _$Data310ToJson(this);
}

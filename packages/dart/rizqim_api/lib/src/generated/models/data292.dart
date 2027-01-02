// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'prices6.dart';

part 'data292.g.dart';

@JsonSerializable()
class Data292 {
  const Data292({
    required this.productId,
    required this.channels,
    required this.prices,
  });

  factory Data292.fromJson(Map<String, Object?> json) =>
      _$Data292FromJson(json);

  @JsonKey(name: 'product_id')
  final int productId;
  final List<dynamic> channels;
  final List<Prices6> prices;

  Map<String, Object?> toJson() => _$Data292ToJson(this);
}

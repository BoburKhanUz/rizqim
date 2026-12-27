// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'prices5.dart';

part 'data248.g.dart';

@JsonSerializable()
class Data248 {
  const Data248({
    required this.productId,
    required this.channels,
    required this.prices,
  });

  factory Data248.fromJson(Map<String, Object?> json) =>
      _$Data248FromJson(json);

  @JsonKey(name: 'product_id')
  final int productId;
  final List<dynamic> channels;
  final List<Prices5> prices;

  Map<String, Object?> toJson() => _$Data248ToJson(this);
}

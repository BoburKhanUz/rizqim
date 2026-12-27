// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'prices5.dart';

part 'data226.g.dart';

@JsonSerializable()
class Data226 {
  const Data226({
    required this.productId,
    required this.channels,
    required this.prices,
  });

  factory Data226.fromJson(Map<String, Object?> json) =>
      _$Data226FromJson(json);

  @JsonKey(name: 'product_id')
  final int productId;
  final List<dynamic> channels;
  final List<Prices5> prices;

  Map<String, Object?> toJson() => _$Data226ToJson(this);
}

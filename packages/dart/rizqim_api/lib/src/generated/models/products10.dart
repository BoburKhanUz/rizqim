// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'products10.g.dart';

@JsonSerializable()
class Products10 {
  const Products10({required this.productId, required this.stationId});

  factory Products10.fromJson(Map<String, Object?> json) =>
      _$Products10FromJson(json);

  @JsonKey(name: 'product_id')
  final int productId;
  @JsonKey(name: 'station_id')
  final int stationId;

  Map<String, Object?> toJson() => _$Products10ToJson(this);
}

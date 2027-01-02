// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'prices7.dart';

part 'data311.g.dart';

@JsonSerializable()
class Data311 {
  const Data311({required this.productId, required this.prices});

  factory Data311.fromJson(Map<String, Object?> json) =>
      _$Data311FromJson(json);

  @JsonKey(name: 'product_id')
  final int productId;
  final List<Prices7> prices;

  Map<String, Object?> toJson() => _$Data311ToJson(this);
}

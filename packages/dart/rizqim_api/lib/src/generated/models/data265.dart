// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'weight_basis.dart';

part 'data265.g.dart';

@JsonSerializable()
class Data265 {
  const Data265({
    required this.productId,
    required this.quickMultipliers,
    required this.waitMinutes,
    required this.weightMode,
  });

  factory Data265.fromJson(Map<String, Object?> json) =>
      _$Data265FromJson(json);

  @JsonKey(name: 'product_id')
  final int productId;
  @JsonKey(name: 'quick_multipliers')
  final List<int>? quickMultipliers;
  @JsonKey(name: 'wait_minutes')
  final int? waitMinutes;
  @JsonKey(name: 'weight_mode')
  final WeightBasis? weightMode;

  Map<String, Object?> toJson() => _$Data265ToJson(this);
}

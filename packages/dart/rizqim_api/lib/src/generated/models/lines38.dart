// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'lines38.g.dart';

@JsonSerializable()
class Lines38 {
  const Lines38({
    required this.type,
    required this.label,
    required this.quantity,
    required this.unitPrice,
    required this.amount,
  });

  factory Lines38.fromJson(Map<String, Object?> json) =>
      _$Lines38FromJson(json);

  final String type;
  final String label;
  final int quantity;
  @JsonKey(name: 'unit_price')
  final num unitPrice;
  final num amount;

  Map<String, Object?> toJson() => _$Lines38ToJson(this);
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'items77.g.dart';

@JsonSerializable()
class Items77 {
  const Items77({
    required this.productId,
    required this.productName,
    required this.unit,
    required this.reason,
    required this.reasonLabel,
    required this.quantity,
  });

  factory Items77.fromJson(Map<String, Object?> json) =>
      _$Items77FromJson(json);

  @JsonKey(name: 'product_id')
  final int productId;
  @JsonKey(name: 'product_name')
  final String? productName;
  final String unit;
  final String reason;
  @JsonKey(name: 'reason_label')
  final String reasonLabel;
  final num quantity;

  Map<String, Object?> toJson() => _$Items77ToJson(this);
}

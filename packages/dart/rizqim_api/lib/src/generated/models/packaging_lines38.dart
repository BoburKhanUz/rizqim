// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'packaging_lines38.g.dart';

@JsonSerializable()
class PackagingLines38 {
  const PackagingLines38({
    required this.ruleId,
    required this.name,
    required this.quantity,
    required this.unit,
    required this.unitPrice,
    required this.amount,
    required this.removed,
  });

  factory PackagingLines38.fromJson(Map<String, Object?> json) =>
      _$PackagingLines38FromJson(json);

  @JsonKey(name: 'rule_id')
  final int? ruleId;
  final String name;
  final int quantity;
  final String? unit;
  @JsonKey(name: 'unit_price')
  final String? unitPrice;
  final String amount;
  final bool removed;

  Map<String, Object?> toJson() => _$PackagingLines38ToJson(this);
}

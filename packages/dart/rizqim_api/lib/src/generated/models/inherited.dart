// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'inherited.g.dart';

@JsonSerializable()
class Inherited {
  const Inherited({
    required this.productId,
    required this.versionNo,
    required this.batchConsumption,
    required this.unitCost,
    required this.status,
    required this.missing,
  });

  factory Inherited.fromJson(Map<String, Object?> json) =>
      _$InheritedFromJson(json);

  @JsonKey(name: 'product_id')
  final int productId;
  @JsonKey(name: 'version_no')
  final int? versionNo;
  @JsonKey(name: 'batch_consumption')
  final String batchConsumption;
  @JsonKey(name: 'unit_cost')
  final String? unitCost;
  final String status;
  final List<int> missing;

  Map<String, Object?> toJson() => _$InheritedToJson(this);
}

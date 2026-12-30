// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'tariff2.g.dart';

@JsonSerializable()
class Tariff2 {
  const Tariff2({
    required this.baseFee,
    required this.includedKm,
    required this.perKmFee,
    required this.maxFee,
    required this.freeDeliveryFrom,
    required this.version,
    required this.own,
    required this.branchId,
    required this.savedAt,
  });

  factory Tariff2.fromJson(Map<String, Object?> json) =>
      _$Tariff2FromJson(json);

  @JsonKey(name: 'base_fee')
  final String baseFee;
  @JsonKey(name: 'included_km')
  final String includedKm;
  @JsonKey(name: 'per_km_fee')
  final String perKmFee;
  @JsonKey(name: 'max_fee')
  final String maxFee;
  @JsonKey(name: 'free_delivery_from')
  final String? freeDeliveryFrom;
  final int version;
  final bool own;
  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'saved_at')
  final String savedAt;

  Map<String, Object?> toJson() => _$Tariff2ToJson(this);
}

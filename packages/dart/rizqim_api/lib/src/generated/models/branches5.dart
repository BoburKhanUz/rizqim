// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'branches5.g.dart';

@JsonSerializable()
class Branches5 {
  const Branches5({
    required this.branchId,
    required this.baseFee,
    required this.includedKm,
    required this.perKmFee,
    required this.maxFee,
    this.freeDeliveryFrom,
  });

  factory Branches5.fromJson(Map<String, Object?> json) =>
      _$Branches5FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'base_fee')
  final num baseFee;
  @JsonKey(name: 'included_km')
  final num includedKm;
  @JsonKey(name: 'per_km_fee')
  final num perKmFee;
  @JsonKey(name: 'max_fee')
  final num maxFee;
  @JsonKey(name: 'free_delivery_from')
  final num? freeDeliveryFrom;

  Map<String, Object?> toJson() => _$Branches5ToJson(this);
}

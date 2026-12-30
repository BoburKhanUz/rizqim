// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'branches5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Branches5 _$Branches5FromJson(Map<String, dynamic> json) => Branches5(
  branchId: (json['branch_id'] as num).toInt(),
  baseFee: json['base_fee'] as num,
  includedKm: json['included_km'] as num,
  perKmFee: json['per_km_fee'] as num,
  maxFee: json['max_fee'] as num,
  freeDeliveryFrom: json['free_delivery_from'] as num?,
);

Map<String, dynamic> _$Branches5ToJson(Branches5 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'base_fee': instance.baseFee,
  'included_km': instance.includedKm,
  'per_km_fee': instance.perKmFee,
  'max_fee': instance.maxFee,
  'free_delivery_from': instance.freeDeliveryFrom,
};

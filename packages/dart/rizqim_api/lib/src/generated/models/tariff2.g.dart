// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'tariff2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Tariff2 _$Tariff2FromJson(Map<String, dynamic> json) => Tariff2(
  baseFee: json['base_fee'] as String,
  includedKm: json['included_km'] as String,
  perKmFee: json['per_km_fee'] as String,
  maxFee: json['max_fee'] as String,
  freeDeliveryFrom: json['free_delivery_from'] as String?,
  version: (json['version'] as num).toInt(),
  own: json['own'] as bool,
  branchId: (json['branch_id'] as num).toInt(),
  savedAt: json['saved_at'] as String,
);

Map<String, dynamic> _$Tariff2ToJson(Tariff2 instance) => <String, dynamic>{
  'base_fee': instance.baseFee,
  'included_km': instance.includedKm,
  'per_km_fee': instance.perKmFee,
  'max_fee': instance.maxFee,
  'free_delivery_from': instance.freeDeliveryFrom,
  'version': instance.version,
  'own': instance.own,
  'branch_id': instance.branchId,
  'saved_at': instance.savedAt,
};

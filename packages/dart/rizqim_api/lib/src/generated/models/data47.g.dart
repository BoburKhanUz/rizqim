// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data47.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data47 _$Data47FromJson(Map<String, dynamic> json) => Data47(
  zone: json['zone'] == null
      ? null
      : Zone.fromJson(json['zone'] as Map<String, dynamic>),
  branch: Branch2.fromJson(json['branch'] as Map<String, dynamic>),
  deliveryPrice: json['delivery_price'] as String,
  minOrderAmount: json['min_order_amount'] as String,
  freeDeliveryApplies: json['free_delivery_applies'] as bool,
  meetsMinOrder: json['meets_min_order'] as bool?,
  eta: json['eta'] == null
      ? null
      : Eta.fromJson(json['eta'] as Map<String, dynamic>),
  pricing: json['pricing'] as String?,
  distanceKm: json['distance_km'] as num?,
  deliveryBy: json['delivery_by'] as String?,
);

Map<String, dynamic> _$Data47ToJson(Data47 instance) => <String, dynamic>{
  'zone': instance.zone,
  'branch': instance.branch,
  'delivery_price': instance.deliveryPrice,
  'min_order_amount': instance.minOrderAmount,
  'free_delivery_applies': instance.freeDeliveryApplies,
  'meets_min_order': instance.meetsMinOrder,
  'eta': instance.eta,
  'pricing': instance.pricing,
  'distance_km': instance.distanceKm,
  'delivery_by': instance.deliveryBy,
};

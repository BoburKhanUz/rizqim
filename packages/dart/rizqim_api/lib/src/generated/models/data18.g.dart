// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data18.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data18 _$Data18FromJson(Map<String, dynamic> json) => Data18(
  zone: Zone.fromJson(json['zone'] as Map<String, dynamic>),
  branch: Branch.fromJson(json['branch'] as Map<String, dynamic>),
  deliveryPrice: json['delivery_price'] as String,
  minOrderAmount: json['min_order_amount'] as String,
  freeDeliveryApplies: json['free_delivery_applies'] as bool,
  meetsMinOrder: json['meets_min_order'] as bool?,
  eta: json['eta'] == null
      ? null
      : Eta.fromJson(json['eta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data18ToJson(Data18 instance) => <String, dynamic>{
  'zone': instance.zone,
  'branch': instance.branch,
  'delivery_price': instance.deliveryPrice,
  'min_order_amount': instance.minOrderAmount,
  'free_delivery_applies': instance.freeDeliveryApplies,
  'meets_min_order': instance.meetsMinOrder,
  'eta': instance.eta,
};

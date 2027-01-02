// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'work3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Work3 _$Work3FromJson(Map<String, dynamic> json) => Work3(
  delivery: json['delivery'] as bool?,
  pickup: json['pickup'] as bool?,
  deliveryFee: json['delivery_fee'] as num?,
  open: json['open'] as String?,
  close: json['close'] as String?,
  staff: json['staff'] == null
      ? null
      : Staff3.fromJson(json['staff'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Work3ToJson(Work3 instance) => <String, dynamic>{
  'delivery': instance.delivery,
  'pickup': instance.pickup,
  'delivery_fee': instance.deliveryFee,
  'open': instance.open,
  'close': instance.close,
  'staff': instance.staff,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'work4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Work4 _$Work4FromJson(Map<String, dynamic> json) => Work4(
  delivery: json['delivery'] as bool,
  pickup: json['pickup'] as bool,
  deliveryFee: json['delivery_fee'] as String?,
  open: json['open'] as String?,
  close: json['close'] as String?,
  staff: json['staff'] == null
      ? null
      : Staff4.fromJson(json['staff'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Work4ToJson(Work4 instance) => <String, dynamic>{
  'delivery': instance.delivery,
  'pickup': instance.pickup,
  'delivery_fee': instance.deliveryFee,
  'open': instance.open,
  'close': instance.close,
  'staff': instance.staff,
};

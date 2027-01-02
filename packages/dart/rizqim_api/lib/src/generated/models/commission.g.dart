// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'commission.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Commission _$CommissionFromJson(Map<String, dynamic> json) => Commission(
  rizqimCourier: json['rizqim_courier'] as String,
  ownDelivery: json['own_delivery'] as String,
  pickup: json['pickup'] as String,
);

Map<String, dynamic> _$CommissionToJson(Commission instance) =>
    <String, dynamic>{
      'rizqim_courier': instance.rizqimCourier,
      'own_delivery': instance.ownDelivery,
      'pickup': instance.pickup,
    };

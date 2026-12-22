// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'summary5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Summary5 _$Summary5FromJson(Map<String, dynamic> json) => Summary5(
  ordersCount: (json['orders_count'] as num).toInt(),
  canceledCount: (json['canceled_count'] as num).toInt(),
  cancelRate: json['cancel_rate'] as String?,
  lostRevenue: json['lost_revenue'] as String,
);

Map<String, dynamic> _$Summary5ToJson(Summary5 instance) => <String, dynamic>{
  'orders_count': instance.ordersCount,
  'canceled_count': instance.canceledCount,
  'cancel_rate': instance.cancelRate,
  'lost_revenue': instance.lostRevenue,
};

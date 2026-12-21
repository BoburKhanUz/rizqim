// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'summary2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Summary2 _$Summary2FromJson(Map<String, dynamic> json) => Summary2(
  ordersCount: (json['orders_count'] as num).toInt(),
  canceledCount: (json['canceled_count'] as num).toInt(),
  cancelRate: json['cancel_rate'] as String?,
  lostRevenue: json['lost_revenue'] as String,
);

Map<String, dynamic> _$Summary2ToJson(Summary2 instance) => <String, dynamic>{
  'orders_count': instance.ordersCount,
  'canceled_count': instance.canceledCount,
  'cancel_rate': instance.cancelRate,
  'lost_revenue': instance.lostRevenue,
};

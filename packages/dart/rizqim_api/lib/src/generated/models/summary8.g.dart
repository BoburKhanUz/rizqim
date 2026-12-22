// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'summary8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Summary8 _$Summary8FromJson(Map<String, dynamic> json) => Summary8(
  ordersCount: (json['orders_count'] as num).toInt(),
  deliveredCount: (json['delivered_count'] as num).toInt(),
  canceledCount: (json['canceled_count'] as num).toInt(),
  refundedCount: (json['refunded_count'] as num).toInt(),
  activeCount: (json['active_count'] as num).toInt(),
  revenue: json['revenue'] as String,
  averageCheck: json['average_check'] as String,
);

Map<String, dynamic> _$Summary8ToJson(Summary8 instance) => <String, dynamic>{
  'orders_count': instance.ordersCount,
  'delivered_count': instance.deliveredCount,
  'canceled_count': instance.canceledCount,
  'refunded_count': instance.refundedCount,
  'active_count': instance.activeCount,
  'revenue': instance.revenue,
  'average_check': instance.averageCheck,
};

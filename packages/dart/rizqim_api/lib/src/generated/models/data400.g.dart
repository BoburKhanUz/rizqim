// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data400.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data400 _$Data400FromJson(Map<String, dynamic> json) => Data400(
  date: json['date'] as String,
  branchId: (json['branch_id'] as num?)?.toInt(),
  ordersCount: (json['orders_count'] as num).toInt(),
  deliveredCount: (json['delivered_count'] as num).toInt(),
  canceledCount: (json['canceled_count'] as num).toInt(),
  refundedCount: (json['refunded_count'] as num).toInt(),
  activeCount: (json['active_count'] as num).toInt(),
  revenue: json['revenue'] as String,
  averageCheck: json['average_check'] as String,
  byStatus: (json['by_status'] as List<dynamic>)
      .map((e) => ByStatus2.fromJson(e as Map<String, dynamic>))
      .toList(),
  alarm: Alarm11.fromJson(json['alarm'] as Map<String, dynamic>),
  computedAt: json['computed_at'] as String,
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data400ToJson(Data400 instance) => <String, dynamic>{
  'date': instance.date,
  'branch_id': instance.branchId,
  'orders_count': instance.ordersCount,
  'delivered_count': instance.deliveredCount,
  'canceled_count': instance.canceledCount,
  'refunded_count': instance.refundedCount,
  'active_count': instance.activeCount,
  'revenue': instance.revenue,
  'average_check': instance.averageCheck,
  'by_status': instance.byStatus,
  'alarm': instance.alarm,
  'computed_at': instance.computedAt,
  'server_time': instance.serverTime,
};

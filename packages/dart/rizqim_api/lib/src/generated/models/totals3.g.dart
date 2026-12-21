// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'totals3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Totals3 _$Totals3FromJson(Map<String, dynamic> json) => Totals3(
  branchId: (json['branch_id'] as num?)?.toInt(),
  name: json['name'] as String?,
  ordersCount: (json['orders_count'] as num).toInt(),
  deliveredCount: (json['delivered_count'] as num).toInt(),
  canceledCount: (json['canceled_count'] as num).toInt(),
  cancelRate: json['cancel_rate'] as String?,
  revenue: json['revenue'] as String,
  averageCheck: json['average_check'] as String,
  averagePrepSeconds: (json['average_prep_seconds'] as num?)?.toInt(),
  averageDeliverySeconds: (json['average_delivery_seconds'] as num?)?.toInt(),
  delta: json['delta'] == null
      ? null
      : Delta2.fromJson(json['delta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Totals3ToJson(Totals3 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'name': instance.name,
  'orders_count': instance.ordersCount,
  'delivered_count': instance.deliveredCount,
  'canceled_count': instance.canceledCount,
  'cancel_rate': instance.cancelRate,
  'revenue': instance.revenue,
  'average_check': instance.averageCheck,
  'average_prep_seconds': instance.averagePrepSeconds,
  'average_delivery_seconds': instance.averageDeliverySeconds,
  'delta': instance.delta,
};

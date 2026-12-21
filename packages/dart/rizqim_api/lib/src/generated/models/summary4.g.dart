// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'summary4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Summary4 _$Summary4FromJson(Map<String, dynamic> json) => Summary4(
  active: (json['active'] as num).toInt(),
  newValue: (json['new'] as num?)?.toInt(),
  returning: (json['returning'] as num?)?.toInt(),
  repeatRate: json['repeat_rate'] as String?,
  deliveredOrders: (json['delivered_orders'] as num).toInt(),
  frequency: json['frequency'] as String?,
  revenue: json['revenue'] as String,
  newRevenue: json['new_revenue'] as String?,
  returningRevenue: json['returning_revenue'] as String?,
  partiallyRefunded: json['partially_refunded'] as String,
);

Map<String, dynamic> _$Summary4ToJson(Summary4 instance) => <String, dynamic>{
  'active': instance.active,
  'new': instance.newValue,
  'returning': instance.returning,
  'repeat_rate': instance.repeatRate,
  'delivered_orders': instance.deliveredOrders,
  'frequency': instance.frequency,
  'revenue': instance.revenue,
  'new_revenue': instance.newRevenue,
  'returning_revenue': instance.returningRevenue,
  'partially_refunded': instance.partiallyRefunded,
};

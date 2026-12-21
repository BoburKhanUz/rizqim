// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'delta2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Delta2 _$Delta2FromJson(Map<String, dynamic> json) => Delta2(
  ordersCount: OrdersCount2.fromJson(
    json['orders_count'] as Map<String, dynamic>,
  ),
  deliveredCount: DeliveredCount2.fromJson(
    json['delivered_count'] as Map<String, dynamic>,
  ),
  revenue: Revenue2.fromJson(json['revenue'] as Map<String, dynamic>),
  averageCheck: AverageCheck2.fromJson(
    json['average_check'] as Map<String, dynamic>,
  ),
  cancelRatePoints: json['cancel_rate_points'] as String?,
);

Map<String, dynamic> _$Delta2ToJson(Delta2 instance) => <String, dynamic>{
  'orders_count': instance.ordersCount,
  'delivered_count': instance.deliveredCount,
  'revenue': instance.revenue,
  'average_check': instance.averageCheck,
  'cancel_rate_points': instance.cancelRatePoints,
};

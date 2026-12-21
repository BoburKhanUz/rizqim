// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'delta.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Delta _$DeltaFromJson(Map<String, dynamic> json) => Delta(
  ordersCount: OrdersCount.fromJson(
    json['orders_count'] as Map<String, dynamic>,
  ),
  deliveredCount: DeliveredCount.fromJson(
    json['delivered_count'] as Map<String, dynamic>,
  ),
  revenue: Revenue.fromJson(json['revenue'] as Map<String, dynamic>),
  averageCheck: AverageCheck.fromJson(
    json['average_check'] as Map<String, dynamic>,
  ),
  cancelRatePoints: json['cancel_rate_points'] as String?,
);

Map<String, dynamic> _$DeltaToJson(Delta instance) => <String, dynamic>{
  'orders_count': instance.ordersCount,
  'delivered_count': instance.deliveredCount,
  'revenue': instance.revenue,
  'average_check': instance.averageCheck,
  'cancel_rate_points': instance.cancelRatePoints,
};

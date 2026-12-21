// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'delta3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Delta3 _$Delta3FromJson(Map<String, dynamic> json) => Delta3(
  ordersCount: OrdersCount3.fromJson(
    json['orders_count'] as Map<String, dynamic>,
  ),
  deliveredCount: DeliveredCount3.fromJson(
    json['delivered_count'] as Map<String, dynamic>,
  ),
  canceledCount: CanceledCount.fromJson(
    json['canceled_count'] as Map<String, dynamic>,
  ),
  refundedCount: RefundedCount.fromJson(
    json['refunded_count'] as Map<String, dynamic>,
  ),
  activeCount: ActiveCount.fromJson(
    json['active_count'] as Map<String, dynamic>,
  ),
  revenue: Revenue3.fromJson(json['revenue'] as Map<String, dynamic>),
  averageCheck: AverageCheck3.fromJson(
    json['average_check'] as Map<String, dynamic>,
  ),
);

Map<String, dynamic> _$Delta3ToJson(Delta3 instance) => <String, dynamic>{
  'orders_count': instance.ordersCount,
  'delivered_count': instance.deliveredCount,
  'canceled_count': instance.canceledCount,
  'refunded_count': instance.refundedCount,
  'active_count': instance.activeCount,
  'revenue': instance.revenue,
  'average_check': instance.averageCheck,
};

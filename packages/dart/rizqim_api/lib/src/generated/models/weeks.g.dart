// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'weeks.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Weeks _$WeeksFromJson(Map<String, dynamic> json) => Weeks(
  weekStart: json['week_start'] as String,
  shown: json['shown'] as bool,
  reason: json['reason'] as String?,
  sessions: (json['sessions'] as num?)?.toInt(),
  addToCartSessions: (json['add_to_cart_sessions'] as num?)?.toInt(),
  checkoutSessions: (json['checkout_sessions'] as num?)?.toInt(),
  orderSessions: (json['order_sessions'] as num?)?.toInt(),
  confirmedSessions: (json['confirmed_sessions'] as num?)?.toInt(),
  deliveredSessions: (json['delivered_sessions'] as num?)?.toInt(),
  ordersWithoutSession: (json['orders_without_session'] as num?)?.toInt(),
);

Map<String, dynamic> _$WeeksToJson(Weeks instance) => <String, dynamic>{
  'week_start': instance.weekStart,
  'shown': instance.shown,
  'reason': instance.reason,
  'sessions': instance.sessions,
  'add_to_cart_sessions': instance.addToCartSessions,
  'checkout_sessions': instance.checkoutSessions,
  'order_sessions': instance.orderSessions,
  'confirmed_sessions': instance.confirmedSessions,
  'delivered_sessions': instance.deliveredSessions,
  'orders_without_session': instance.ordersWithoutSession,
};

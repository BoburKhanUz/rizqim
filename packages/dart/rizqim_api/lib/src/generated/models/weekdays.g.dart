// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'weekdays.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Weekdays _$WeekdaysFromJson(Map<String, dynamic> json) => Weekdays(
  weekday: (json['weekday'] as num).toInt(),
  label: json['label'] as String,
  days: (json['days'] as num).toInt(),
  orders: (json['orders'] as num).toInt(),
  delivered: (json['delivered'] as num).toInt(),
  revenue: json['revenue'] as String,
);

Map<String, dynamic> _$WeekdaysToJson(Weekdays instance) => <String, dynamic>{
  'weekday': instance.weekday,
  'label': instance.label,
  'days': instance.days,
  'orders': instance.orders,
  'delivered': instance.delivered,
  'revenue': instance.revenue,
};

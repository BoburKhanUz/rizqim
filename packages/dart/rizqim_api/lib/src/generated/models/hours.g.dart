// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'hours.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Hours _$HoursFromJson(Map<String, dynamic> json) => Hours(
  hour: (json['hour'] as num).toInt(),
  payments: (json['payments'] as num).toInt(),
  bills: (json['bills'] as num).toInt(),
  revenue: json['revenue'] as String,
  onlineOrders: (json['online_orders'] as num).toInt(),
  onlineRevenue: json['online_revenue'] as String,
  averagePerDay: json['average_per_day'] as String,
);

Map<String, dynamic> _$HoursToJson(Hours instance) => <String, dynamic>{
  'hour': instance.hour,
  'payments': instance.payments,
  'bills': instance.bills,
  'revenue': instance.revenue,
  'online_orders': instance.onlineOrders,
  'online_revenue': instance.onlineRevenue,
  'average_per_day': instance.averagePerDay,
};

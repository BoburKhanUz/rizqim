// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'series2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Series2 _$Series2FromJson(Map<String, dynamic> json) => Series2(
  date: json['date'] as String,
  orders: (json['orders'] as num).toInt(),
  delivered: (json['delivered'] as num).toInt(),
  revenue: json['revenue'] as String,
);

Map<String, dynamic> _$Series2ToJson(Series2 instance) => <String, dynamic>{
  'date': instance.date,
  'orders': instance.orders,
  'delivered': instance.delivered,
  'revenue': instance.revenue,
};

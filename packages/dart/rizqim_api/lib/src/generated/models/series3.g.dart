// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'series3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Series3 _$Series3FromJson(Map<String, dynamic> json) => Series3(
  date: json['date'] as String,
  orders: (json['orders'] as num).toInt(),
  delivered: (json['delivered'] as num).toInt(),
  revenue: json['revenue'] as String,
);

Map<String, dynamic> _$Series3ToJson(Series3 instance) => <String, dynamic>{
  'date': instance.date,
  'orders': instance.orders,
  'delivered': instance.delivered,
  'revenue': instance.revenue,
};

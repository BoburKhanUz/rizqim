// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'series.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Series _$SeriesFromJson(Map<String, dynamic> json) => Series(
  date: json['date'] as String,
  visits: (json['visits'] as num).toInt(),
  signups: (json['signups'] as num).toInt(),
  orders: (json['orders'] as num).toInt(),
  revenue: json['revenue'] as String,
);

Map<String, dynamic> _$SeriesToJson(Series instance) => <String, dynamic>{
  'date': instance.date,
  'visits': instance.visits,
  'signups': instance.signups,
  'orders': instance.orders,
  'revenue': instance.revenue,
};

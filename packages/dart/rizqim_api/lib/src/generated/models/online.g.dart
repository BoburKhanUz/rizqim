// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'online.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Online _$OnlineFromJson(Map<String, dynamic> json) => Online(
  orders: (json['orders'] as num).toInt(),
  revenue: json['revenue'] as String,
);

Map<String, dynamic> _$OnlineToJson(Online instance) => <String, dynamic>{
  'orders': instance.orders,
  'revenue': instance.revenue,
};

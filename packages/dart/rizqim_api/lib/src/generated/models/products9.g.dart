// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'products9.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Products9 _$Products9FromJson(Map<String, dynamic> json) => Products9(
  name: json['name'] as String,
  quantity: json['quantity'] as num,
  revenue: json['revenue'] as String,
  orders: (json['orders'] as num).toInt(),
);

Map<String, dynamic> _$Products9ToJson(Products9 instance) => <String, dynamic>{
  'name': instance.name,
  'quantity': instance.quantity,
  'revenue': instance.revenue,
  'orders': instance.orders,
};

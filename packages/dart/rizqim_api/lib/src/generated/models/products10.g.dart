// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'products10.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Products10 _$Products10FromJson(Map<String, dynamic> json) => Products10(
  name: json['name'] as String,
  quantity: json['quantity'] as num,
  revenue: json['revenue'] as String,
  orders: (json['orders'] as num).toInt(),
);

Map<String, dynamic> _$Products10ToJson(Products10 instance) =>
    <String, dynamic>{
      'name': instance.name,
      'quantity': instance.quantity,
      'revenue': instance.revenue,
      'orders': instance.orders,
    };

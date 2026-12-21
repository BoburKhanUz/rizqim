// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'anonymous.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Anonymous _$AnonymousFromJson(Map<String, dynamic> json) => Anonymous(
  orders: (json['orders'] as num).toInt(),
  revenue: json['revenue'] as String,
);

Map<String, dynamic> _$AnonymousToJson(Anonymous instance) => <String, dynamic>{
  'orders': instance.orders,
  'revenue': instance.revenue,
};

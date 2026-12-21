// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'top.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Top _$TopFromJson(Map<String, dynamic> json) => Top(
  key: json['key'] as String,
  name: json['name'] as String,
  phone: json['phone'] as String?,
  orders: (json['orders'] as num).toInt(),
  revenue: json['revenue'] as String,
  lastOrderOn: json['last_order_on'] as String,
);

Map<String, dynamic> _$TopToJson(Top instance) => <String, dynamic>{
  'key': instance.key,
  'name': instance.name,
  'phone': instance.phone,
  'orders': instance.orders,
  'revenue': instance.revenue,
  'last_order_on': instance.lastOrderOn,
};

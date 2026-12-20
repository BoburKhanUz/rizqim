// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'top_products2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

TopProducts2 _$TopProducts2FromJson(Map<String, dynamic> json) => TopProducts2(
  name: json['name'] as String,
  quantity: json['quantity'] as num,
  revenue: json['revenue'] as String,
  orders: (json['orders'] as num).toInt(),
);

Map<String, dynamic> _$TopProducts2ToJson(TopProducts2 instance) =>
    <String, dynamic>{
      'name': instance.name,
      'quantity': instance.quantity,
      'revenue': instance.revenue,
      'orders': instance.orders,
    };

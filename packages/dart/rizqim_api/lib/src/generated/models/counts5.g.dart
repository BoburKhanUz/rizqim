// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'counts5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Counts5 _$Counts5FromJson(Map<String, dynamic> json) => Counts5(
  signups: (json['signups'] as num).toInt(),
  customersOrdered: (json['customers_ordered'] as num).toInt(),
  orders: (json['orders'] as num).toInt(),
  revenue: json['revenue'] as String,
);

Map<String, dynamic> _$Counts5ToJson(Counts5 instance) => <String, dynamic>{
  'signups': instance.signups,
  'customers_ordered': instance.customersOrdered,
  'orders': instance.orders,
  'revenue': instance.revenue,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'counts6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Counts6 _$Counts6FromJson(Map<String, dynamic> json) => Counts6(
  signups: (json['signups'] as num).toInt(),
  customersOrdered: (json['customers_ordered'] as num).toInt(),
  orders: (json['orders'] as num).toInt(),
  revenue: json['revenue'] as String,
);

Map<String, dynamic> _$Counts6ToJson(Counts6 instance) => <String, dynamic>{
  'signups': instance.signups,
  'customers_ordered': instance.customersOrdered,
  'orders': instance.orders,
  'revenue': instance.revenue,
};

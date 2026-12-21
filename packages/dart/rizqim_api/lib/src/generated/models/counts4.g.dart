// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'counts4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Counts4 _$Counts4FromJson(Map<String, dynamic> json) => Counts4(
  signups: (json['signups'] as num).toInt(),
  customersOrdered: (json['customers_ordered'] as num).toInt(),
  orders: (json['orders'] as num).toInt(),
  revenue: json['revenue'] as String,
);

Map<String, dynamic> _$Counts4ToJson(Counts4 instance) => <String, dynamic>{
  'signups': instance.signups,
  'customers_ordered': instance.customersOrdered,
  'orders': instance.orders,
  'revenue': instance.revenue,
};

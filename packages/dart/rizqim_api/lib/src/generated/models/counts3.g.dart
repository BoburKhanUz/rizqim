// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'counts3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Counts3 _$Counts3FromJson(Map<String, dynamic> json) => Counts3(
  signups: (json['signups'] as num).toInt(),
  customersOrdered: (json['customers_ordered'] as num).toInt(),
  orders: (json['orders'] as num).toInt(),
  revenue: json['revenue'] as String,
);

Map<String, dynamic> _$Counts3ToJson(Counts3 instance) => <String, dynamic>{
  'signups': instance.signups,
  'customers_ordered': instance.customersOrdered,
  'orders': instance.orders,
  'revenue': instance.revenue,
};

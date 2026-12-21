// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'counts2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Counts2 _$Counts2FromJson(Map<String, dynamic> json) => Counts2(
  signups: (json['signups'] as num).toInt(),
  customersOrdered: (json['customers_ordered'] as num).toInt(),
  orders: (json['orders'] as num).toInt(),
  revenue: json['revenue'] as String,
);

Map<String, dynamic> _$Counts2ToJson(Counts2 instance) => <String, dynamic>{
  'signups': instance.signups,
  'customers_ordered': instance.customersOrdered,
  'orders': instance.orders,
  'revenue': instance.revenue,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'totals2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Totals2 _$Totals2FromJson(Map<String, dynamic> json) => Totals2(
  signups: (json['signups'] as num).toInt(),
  customersOrdered: (json['customers_ordered'] as num).toInt(),
  orders: (json['orders'] as num).toInt(),
  revenue: json['revenue'] as String,
);

Map<String, dynamic> _$Totals2ToJson(Totals2 instance) => <String, dynamic>{
  'signups': instance.signups,
  'customers_ordered': instance.customersOrdered,
  'orders': instance.orders,
  'revenue': instance.revenue,
};

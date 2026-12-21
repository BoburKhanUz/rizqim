// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'cohorts.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Cohorts _$CohortsFromJson(Map<String, dynamic> json) => Cohorts(
  cohort: json['cohort'] as String,
  customers: (json['customers'] as num).toInt(),
  retention: (json['retention'] as List<dynamic>)
      .map((e) => e as String?)
      .toList(),
  orders: (json['orders'] as List<dynamic>)
      .map((e) => (e as num?)?.toInt())
      .toList(),
  revenue: (json['revenue'] as List<dynamic>).map((e) => e as String?).toList(),
  ltv: (json['ltv'] as List<dynamic>).map((e) => e as String?).toList(),
);

Map<String, dynamic> _$CohortsToJson(Cohorts instance) => <String, dynamic>{
  'cohort': instance.cohort,
  'customers': instance.customers,
  'retention': instance.retention,
  'orders': instance.orders,
  'revenue': instance.revenue,
  'ltv': instance.ltv,
};

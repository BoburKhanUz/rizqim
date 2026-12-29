// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data303.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data303 _$Data303FromJson(Map<String, dynamic> json) => Data303(
  period: json['period'] as String,
  periodLabel: json['period_label'] as String,
  salesAttribution: json['sales_attribution'] as String,
  salesAttributionLabel: json['sales_attribution_label'] as String,
);

Map<String, dynamic> _$Data303ToJson(Data303 instance) => <String, dynamic>{
  'period': instance.period,
  'period_label': instance.periodLabel,
  'sales_attribution': instance.salesAttribution,
  'sales_attribution_label': instance.salesAttributionLabel,
};

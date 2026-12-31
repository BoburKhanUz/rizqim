// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data307.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data307 _$Data307FromJson(Map<String, dynamic> json) => Data307(
  period: Period9.fromJson(json['period'] as Map<String, dynamic>),
  collecting: json['collecting'] as bool,
  dataSince: json['data_since'] as String?,
  minGroup: (json['min_group'] as num).toInt(),
  suppressedWeeks: (json['suppressed_weeks'] as num).toInt(),
  products: (json['products'] as List<dynamic>)
      .map((e) => Products9.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data307ToJson(Data307 instance) => <String, dynamic>{
  'period': instance.period,
  'collecting': instance.collecting,
  'data_since': instance.dataSince,
  'min_group': instance.minGroup,
  'suppressed_weeks': instance.suppressedWeeks,
  'products': instance.products,
};

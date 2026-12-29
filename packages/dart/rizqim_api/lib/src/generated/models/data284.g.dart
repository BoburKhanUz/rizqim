// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data284.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data284 _$Data284FromJson(Map<String, dynamic> json) => Data284(
  period: Period9.fromJson(json['period'] as Map<String, dynamic>),
  collecting: json['collecting'] as bool,
  dataSince: json['data_since'] as String?,
  minGroup: (json['min_group'] as num).toInt(),
  suppressedWeeks: (json['suppressed_weeks'] as num).toInt(),
  products: (json['products'] as List<dynamic>)
      .map((e) => Products9.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data284ToJson(Data284 instance) => <String, dynamic>{
  'period': instance.period,
  'collecting': instance.collecting,
  'data_since': instance.dataSince,
  'min_group': instance.minGroup,
  'suppressed_weeks': instance.suppressedWeeks,
  'products': instance.products,
};

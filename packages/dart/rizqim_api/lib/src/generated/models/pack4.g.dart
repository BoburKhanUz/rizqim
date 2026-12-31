// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'pack4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Pack4 _$Pack4FromJson(Map<String, dynamic> json) => Pack4(
  count: json['count'] as String,
  unit: StockPackUnit.fromJson(json['unit'] as String),
  label: json['label'] as String,
  each: json['each'] as String?,
);

Map<String, dynamic> _$Pack4ToJson(Pack4 instance) => <String, dynamic>{
  'count': instance.count,
  'unit': instance.unit,
  'label': instance.label,
  'each': instance.each,
};

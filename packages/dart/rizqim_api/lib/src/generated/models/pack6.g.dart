// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'pack6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Pack6 _$Pack6FromJson(Map<String, dynamic> json) => Pack6(
  count: json['count'] as String,
  unit: StockPackUnit.fromJson(json['unit'] as String),
  label: json['label'] as String,
  each: json['each'] as String?,
);

Map<String, dynamic> _$Pack6ToJson(Pack6 instance) => <String, dynamic>{
  'count': instance.count,
  'unit': instance.unit,
  'label': instance.label,
  'each': instance.each,
};

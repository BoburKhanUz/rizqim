// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'pack3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Pack3 _$Pack3FromJson(Map<String, dynamic> json) => Pack3(
  count: json['count'] as String,
  unit: StockPackUnit.fromJson(json['unit'] as String),
  label: json['label'] as String,
  each: json['each'] as String?,
);

Map<String, dynamic> _$Pack3ToJson(Pack3 instance) => <String, dynamic>{
  'count': instance.count,
  'unit': instance.unit,
  'label': instance.label,
  'each': instance.each,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'pack.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Pack _$PackFromJson(Map<String, dynamic> json) => Pack(
  count: json['count'] as String,
  unit: StockPackUnit.fromJson(json['unit'] as String),
  label: json['label'] as String,
  each: json['each'] as String?,
);

Map<String, dynamic> _$PackToJson(Pack instance) => <String, dynamic>{
  'count': instance.count,
  'unit': instance.unit,
  'label': instance.label,
  'each': instance.each,
};

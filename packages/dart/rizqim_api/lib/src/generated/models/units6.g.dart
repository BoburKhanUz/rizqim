// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'units6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Units6 _$Units6FromJson(Map<String, dynamic> json) => Units6(
  unit: StockRowUnit.fromJson(json['unit'] as String),
  label: json['label'] as String,
  each: json['each'] as String?,
);

Map<String, dynamic> _$Units6ToJson(Units6 instance) => <String, dynamic>{
  'unit': instance.unit,
  'label': instance.label,
  'each': instance.each,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'units2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Units2 _$Units2FromJson(Map<String, dynamic> json) => Units2(
  unit: StockRowUnit.fromJson(json['unit'] as String),
  label: json['label'] as String,
  each: json['each'] as String?,
);

Map<String, dynamic> _$Units2ToJson(Units2 instance) => <String, dynamic>{
  'unit': instance.unit,
  'label': instance.label,
  'each': instance.each,
};

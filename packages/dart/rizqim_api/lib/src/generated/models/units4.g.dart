// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'units4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Units4 _$Units4FromJson(Map<String, dynamic> json) => Units4(
  unit: StockRowUnit.fromJson(json['unit'] as String),
  label: json['label'] as String,
  each: json['each'] as String?,
);

Map<String, dynamic> _$Units4ToJson(Units4 instance) => <String, dynamic>{
  'unit': instance.unit,
  'label': instance.label,
  'each': instance.each,
};

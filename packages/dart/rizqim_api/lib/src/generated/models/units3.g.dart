// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'units3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Units3 _$Units3FromJson(Map<String, dynamic> json) => Units3(
  unit: StockRowUnit.fromJson(json['unit'] as String),
  label: json['label'] as String,
  each: json['each'] as String?,
);

Map<String, dynamic> _$Units3ToJson(Units3 instance) => <String, dynamic>{
  'unit': instance.unit,
  'label': instance.label,
  'each': instance.each,
};

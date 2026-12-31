// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'units5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Units5 _$Units5FromJson(Map<String, dynamic> json) => Units5(
  unit: StockRowUnit.fromJson(json['unit'] as String),
  label: json['label'] as String,
  each: json['each'] as String?,
);

Map<String, dynamic> _$Units5ToJson(Units5 instance) => <String, dynamic>{
  'unit': instance.unit,
  'label': instance.label,
  'each': instance.each,
};

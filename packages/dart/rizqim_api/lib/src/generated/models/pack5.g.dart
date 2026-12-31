// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'pack5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Pack5 _$Pack5FromJson(Map<String, dynamic> json) => Pack5(
  count: json['count'] as String,
  unit: StockPackUnit.fromJson(json['unit'] as String),
  label: json['label'] as String,
  each: json['each'] as String?,
);

Map<String, dynamic> _$Pack5ToJson(Pack5 instance) => <String, dynamic>{
  'count': instance.count,
  'unit': instance.unit,
  'label': instance.label,
  'each': instance.each,
};

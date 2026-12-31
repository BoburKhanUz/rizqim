// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'pack2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Pack2 _$Pack2FromJson(Map<String, dynamic> json) => Pack2(
  count: json['count'] as String,
  unit: StockPackUnit.fromJson(json['unit'] as String),
  label: json['label'] as String,
  each: json['each'] as String?,
);

Map<String, dynamic> _$Pack2ToJson(Pack2 instance) => <String, dynamic>{
  'count': instance.count,
  'unit': instance.unit,
  'label': instance.label,
  'each': instance.each,
};

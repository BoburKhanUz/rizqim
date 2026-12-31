// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'new_value6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

NewValue6 _$NewValue6FromJson(Map<String, dynamic> json) => NewValue6(
  name: json['name'] as String,
  baseUnit: MenuUnit.fromJson(json['base_unit'] as String),
  unit: StockRowUnit.fromJson(json['unit'] as String),
);

Map<String, dynamic> _$NewValue6ToJson(NewValue6 instance) => <String, dynamic>{
  'name': instance.name,
  'base_unit': instance.baseUnit,
  'unit': instance.unit,
};

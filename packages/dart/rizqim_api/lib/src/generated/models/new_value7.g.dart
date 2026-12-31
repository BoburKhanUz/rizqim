// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'new_value7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

NewValue7 _$NewValue7FromJson(Map<String, dynamic> json) => NewValue7(
  name: json['name'] as String,
  baseUnit: MenuUnit.fromJson(json['base_unit'] as String),
  unit: StockRowUnit.fromJson(json['unit'] as String),
);

Map<String, dynamic> _$NewValue7ToJson(NewValue7 instance) => <String, dynamic>{
  'name': instance.name,
  'base_unit': instance.baseUnit,
  'unit': instance.unit,
};

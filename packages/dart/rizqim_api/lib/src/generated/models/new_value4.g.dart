// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'new_value4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

NewValue4 _$NewValue4FromJson(Map<String, dynamic> json) => NewValue4(
  name: json['name'] as String,
  baseUnit: MenuUnit.fromJson(json['base_unit'] as String),
  unit: StockRowUnit.fromJson(json['unit'] as String),
);

Map<String, dynamic> _$NewValue4ToJson(NewValue4 instance) => <String, dynamic>{
  'name': instance.name,
  'base_unit': instance.baseUnit,
  'unit': instance.unit,
};

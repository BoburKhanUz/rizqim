// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'new_value2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

NewValue2 _$NewValue2FromJson(Map<String, dynamic> json) => NewValue2(
  name: json['name'] as String,
  baseUnit: MenuUnit.fromJson(json['base_unit'] as String),
  unit: StockRowUnit.fromJson(json['unit'] as String),
);

Map<String, dynamic> _$NewValue2ToJson(NewValue2 instance) => <String, dynamic>{
  'name': instance.name,
  'base_unit': instance.baseUnit,
  'unit': instance.unit,
};

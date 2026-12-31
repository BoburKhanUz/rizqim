// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'new_value3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

NewValue3 _$NewValue3FromJson(Map<String, dynamic> json) => NewValue3(
  name: json['name'] as String,
  baseUnit: MenuUnit.fromJson(json['base_unit'] as String),
  unit: StockRowUnit.fromJson(json['unit'] as String),
);

Map<String, dynamic> _$NewValue3ToJson(NewValue3 instance) => <String, dynamic>{
  'name': instance.name,
  'base_unit': instance.baseUnit,
  'unit': instance.unit,
};

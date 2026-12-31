// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'new_value.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

NewValue _$NewValueFromJson(Map<String, dynamic> json) => NewValue(
  name: json['name'] as String,
  baseUnit: MenuUnit.fromJson(json['base_unit'] as String),
  unit: StockRowUnit.fromJson(json['unit'] as String),
);

Map<String, dynamic> _$NewValueToJson(NewValue instance) => <String, dynamic>{
  'name': instance.name,
  'base_unit': instance.baseUnit,
  'unit': instance.unit,
};

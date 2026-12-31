// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'new_value5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

NewValue5 _$NewValue5FromJson(Map<String, dynamic> json) => NewValue5(
  name: json['name'] as String?,
  baseUnit: json['base_unit'] == null
      ? null
      : MenuUnit.fromJson(json['base_unit'] as String),
  unit: json['unit'] == null
      ? null
      : StockRowUnit.fromJson(json['unit'] as String),
);

Map<String, dynamic> _$NewValue5ToJson(NewValue5 instance) => <String, dynamic>{
  'name': instance.name,
  'base_unit': instance.baseUnit,
  'unit': instance.unit,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data285.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data285 _$Data285FromJson(Map<String, dynamic> json) => Data285(
  settings: Settings3.fromJson(json['settings'] as Map<String, dynamic>),
  merchants: (json['merchants'] as List<dynamic>)
      .map((e) => Merchants.fromJson(e as Map<String, dynamic>))
      .toList(),
  options: Options4.fromJson(json['options'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data285ToJson(Data285 instance) => <String, dynamic>{
  'settings': instance.settings,
  'merchants': instance.merchants,
  'options': instance.options,
};

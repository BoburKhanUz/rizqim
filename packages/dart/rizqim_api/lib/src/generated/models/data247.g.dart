// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data247.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data247 _$Data247FromJson(Map<String, dynamic> json) => Data247(
  settings: Settings3.fromJson(json['settings'] as Map<String, dynamic>),
  merchants: (json['merchants'] as List<dynamic>)
      .map((e) => Merchants2.fromJson(e as Map<String, dynamic>))
      .toList(),
  options: Options5.fromJson(json['options'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data247ToJson(Data247 instance) => <String, dynamic>{
  'settings': instance.settings,
  'merchants': instance.merchants,
  'options': instance.options,
};

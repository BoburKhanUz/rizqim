// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data236.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data236 _$Data236FromJson(Map<String, dynamic> json) => Data236(
  settings: Settings3.fromJson(json['settings'] as Map<String, dynamic>),
  merchants: (json['merchants'] as List<dynamic>)
      .map((e) => Merchants2.fromJson(e as Map<String, dynamic>))
      .toList(),
  options: Options5.fromJson(json['options'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data236ToJson(Data236 instance) => <String, dynamic>{
  'settings': instance.settings,
  'merchants': instance.merchants,
  'options': instance.options,
};

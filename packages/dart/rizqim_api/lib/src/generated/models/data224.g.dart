// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data224.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data224 _$Data224FromJson(Map<String, dynamic> json) => Data224(
  settings: Settings3.fromJson(json['settings'] as Map<String, dynamic>),
  merchants: (json['merchants'] as List<dynamic>)
      .map((e) => Merchants2.fromJson(e as Map<String, dynamic>))
      .toList(),
  options: Options5.fromJson(json['options'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data224ToJson(Data224 instance) => <String, dynamic>{
  'settings': instance.settings,
  'merchants': instance.merchants,
  'options': instance.options,
};

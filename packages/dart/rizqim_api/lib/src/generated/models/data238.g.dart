// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data238.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data238 _$Data238FromJson(Map<String, dynamic> json) => Data238(
  settings: Settings2.fromJson(json['settings'] as Map<String, dynamic>),
  merchants: (json['merchants'] as List<dynamic>)
      .map((e) => Merchants.fromJson(e as Map<String, dynamic>))
      .toList(),
  options: Options4.fromJson(json['options'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data238ToJson(Data238 instance) => <String, dynamic>{
  'settings': instance.settings,
  'merchants': instance.merchants,
  'options': instance.options,
};

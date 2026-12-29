// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data243.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data243 _$Data243FromJson(Map<String, dynamic> json) => Data243(
  settings: Settings2.fromJson(json['settings'] as Map<String, dynamic>),
  merchants: (json['merchants'] as List<dynamic>)
      .map((e) => Merchants.fromJson(e as Map<String, dynamic>))
      .toList(),
  options: Options4.fromJson(json['options'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data243ToJson(Data243 instance) => <String, dynamic>{
  'settings': instance.settings,
  'merchants': instance.merchants,
  'options': instance.options,
};

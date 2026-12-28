// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data102.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data102 _$Data102FromJson(Map<String, dynamic> json) => Data102(
  brands: (json['brands'] as List<dynamic>).map((e) => e as String).toList(),
  channelsAvailable: json['channels_available'] as List<dynamic>,
);

Map<String, dynamic> _$Data102ToJson(Data102 instance) => <String, dynamic>{
  'brands': instance.brands,
  'channels_available': instance.channelsAvailable,
};

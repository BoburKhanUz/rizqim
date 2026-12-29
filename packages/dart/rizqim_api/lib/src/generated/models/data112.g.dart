// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data112.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data112 _$Data112FromJson(Map<String, dynamic> json) => Data112(
  brands: (json['brands'] as List<dynamic>).map((e) => e as String).toList(),
  channelsAvailable: json['channels_available'] as List<dynamic>,
);

Map<String, dynamic> _$Data112ToJson(Data112 instance) => <String, dynamic>{
  'brands': instance.brands,
  'channels_available': instance.channelsAvailable,
};

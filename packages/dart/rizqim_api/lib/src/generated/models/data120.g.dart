// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data120.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data120 _$Data120FromJson(Map<String, dynamic> json) => Data120(
  brands: (json['brands'] as List<dynamic>).map((e) => e as String).toList(),
  channelsAvailable: json['channels_available'] as List<dynamic>,
);

Map<String, dynamic> _$Data120ToJson(Data120 instance) => <String, dynamic>{
  'brands': instance.brands,
  'channels_available': instance.channelsAvailable,
};

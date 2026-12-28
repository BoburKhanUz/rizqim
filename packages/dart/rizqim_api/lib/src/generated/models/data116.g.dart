// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data116.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data116 _$Data116FromJson(Map<String, dynamic> json) => Data116(
  brands: (json['brands'] as List<dynamic>).map((e) => e as String).toList(),
  channelsAvailable: json['channels_available'] as List<dynamic>,
);

Map<String, dynamic> _$Data116ToJson(Data116 instance) => <String, dynamic>{
  'brands': instance.brands,
  'channels_available': instance.channelsAvailable,
};

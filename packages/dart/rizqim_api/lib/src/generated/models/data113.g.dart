// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data113.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data113 _$Data113FromJson(Map<String, dynamic> json) => Data113(
  brands: (json['brands'] as List<dynamic>).map((e) => e as String).toList(),
  channelsAvailable: json['channels_available'] as List<dynamic>,
);

Map<String, dynamic> _$Data113ToJson(Data113 instance) => <String, dynamic>{
  'brands': instance.brands,
  'channels_available': instance.channelsAvailable,
};

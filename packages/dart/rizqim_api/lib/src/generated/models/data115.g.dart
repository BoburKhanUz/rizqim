// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data115.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data115 _$Data115FromJson(Map<String, dynamic> json) => Data115(
  rates: (json['rates'] as List<dynamic>)
      .map((e) => Rates2.fromJson(e as Map<String, dynamic>))
      .toList(),
  channels: json['channels'] as List<dynamic>,
);

Map<String, dynamic> _$Data115ToJson(Data115 instance) => <String, dynamic>{
  'rates': instance.rates,
  'channels': instance.channels,
};

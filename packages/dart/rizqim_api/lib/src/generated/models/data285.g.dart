// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data285.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data285 _$Data285FromJson(Map<String, dynamic> json) => Data285(
  channels: json['channels'] as List<dynamic>,
  settings: (json['settings'] as List<dynamic>)
      .map((e) => Settings6.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data285ToJson(Data285 instance) => <String, dynamic>{
  'channels': instance.channels,
  'settings': instance.settings,
};

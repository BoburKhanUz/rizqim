// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data293.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data293 _$Data293FromJson(Map<String, dynamic> json) => Data293(
  channels: json['channels'] as List<dynamic>,
  settings: (json['settings'] as List<dynamic>)
      .map((e) => Settings6.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data293ToJson(Data293 instance) => <String, dynamic>{
  'channels': instance.channels,
  'settings': instance.settings,
};

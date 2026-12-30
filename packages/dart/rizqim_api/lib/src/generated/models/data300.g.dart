// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data300.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data300 _$Data300FromJson(Map<String, dynamic> json) => Data300(
  channels: json['channels'] as List<dynamic>,
  settings: (json['settings'] as List<dynamic>)
      .map((e) => Settings6.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data300ToJson(Data300 instance) => <String, dynamic>{
  'channels': instance.channels,
  'settings': instance.settings,
};

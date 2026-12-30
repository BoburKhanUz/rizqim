// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data309.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data309 _$Data309FromJson(Map<String, dynamic> json) => Data309(
  channels: json['channels'] as List<dynamic>,
  settings: (json['settings'] as List<dynamic>)
      .map((e) => Settings7.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data309ToJson(Data309 instance) => <String, dynamic>{
  'channels': instance.channels,
  'settings': instance.settings,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data318.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data318 _$Data318FromJson(Map<String, dynamic> json) => Data318(
  channels: json['channels'] as List<dynamic>,
  settings: (json['settings'] as List<dynamic>)
      .map((e) => Settings7.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data318ToJson(Data318 instance) => <String, dynamic>{
  'channels': instance.channels,
  'settings': instance.settings,
};

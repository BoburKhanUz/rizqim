// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data288.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data288 _$Data288FromJson(Map<String, dynamic> json) => Data288(
  channels: json['channels'] as List<dynamic>,
  settings: (json['settings'] as List<dynamic>)
      .map((e) => Settings6.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data288ToJson(Data288 instance) => <String, dynamic>{
  'channels': instance.channels,
  'settings': instance.settings,
};

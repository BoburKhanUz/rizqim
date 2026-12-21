// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data205.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data205 _$Data205FromJson(Map<String, dynamic> json) => Data205(
  channels: json['channels'] as List<dynamic>,
  settings: (json['settings'] as List<dynamic>)
      .map((e) => Settings5.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data205ToJson(Data205 instance) => <String, dynamic>{
  'channels': instance.channels,
  'settings': instance.settings,
};

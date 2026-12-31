// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data317.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data317 _$Data317FromJson(Map<String, dynamic> json) => Data317(
  channels: json['channels'] as List<dynamic>,
  settings: (json['settings'] as List<dynamic>)
      .map((e) => Settings7.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data317ToJson(Data317 instance) => <String, dynamic>{
  'channels': instance.channels,
  'settings': instance.settings,
};

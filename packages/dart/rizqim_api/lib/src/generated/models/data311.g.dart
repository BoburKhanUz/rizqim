// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data311.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data311 _$Data311FromJson(Map<String, dynamic> json) => Data311(
  channels: json['channels'] as List<dynamic>,
  settings: (json['settings'] as List<dynamic>)
      .map((e) => Settings7.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data311ToJson(Data311 instance) => <String, dynamic>{
  'channels': instance.channels,
  'settings': instance.settings,
};

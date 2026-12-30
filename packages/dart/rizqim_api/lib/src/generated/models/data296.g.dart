// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data296.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data296 _$Data296FromJson(Map<String, dynamic> json) => Data296(
  channels: json['channels'] as List<dynamic>,
  settings: (json['settings'] as List<dynamic>)
      .map((e) => Settings6.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data296ToJson(Data296 instance) => <String, dynamic>{
  'channels': instance.channels,
  'settings': instance.settings,
};

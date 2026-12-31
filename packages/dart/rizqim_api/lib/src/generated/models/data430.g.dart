// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data430.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data430 _$Data430FromJson(Map<String, dynamic> json) => Data430(
  channel: Channel.fromJson(json['channel'] as String),
  queued: json['queued'] as bool,
);

Map<String, dynamic> _$Data430ToJson(Data430 instance) => <String, dynamic>{
  'channel': instance.channel,
  'queued': instance.queued,
};

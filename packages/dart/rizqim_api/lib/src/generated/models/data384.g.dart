// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data384.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data384 _$Data384FromJson(Map<String, dynamic> json) => Data384(
  events: (json['events'] as List<dynamic>)
      .map((e) => Events2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data384ToJson(Data384 instance) => <String, dynamic>{
  'events': instance.events,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data247.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data247 _$Data247FromJson(Map<String, dynamic> json) => Data247(
  events: (json['events'] as List<dynamic>)
      .map((e) => Events2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data247ToJson(Data247 instance) => <String, dynamic>{
  'events': instance.events,
};

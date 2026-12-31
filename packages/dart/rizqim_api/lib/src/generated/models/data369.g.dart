// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data369.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data369 _$Data369FromJson(Map<String, dynamic> json) => Data369(
  events: (json['events'] as List<dynamic>)
      .map((e) => Events2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data369ToJson(Data369 instance) => <String, dynamic>{
  'events': instance.events,
};

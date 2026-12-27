// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data326.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data326 _$Data326FromJson(Map<String, dynamic> json) => Data326(
  events: (json['events'] as List<dynamic>)
      .map((e) => Events2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data326ToJson(Data326 instance) => <String, dynamic>{
  'events': instance.events,
};

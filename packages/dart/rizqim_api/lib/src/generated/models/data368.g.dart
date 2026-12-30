// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data368.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data368 _$Data368FromJson(Map<String, dynamic> json) => Data368(
  events: (json['events'] as List<dynamic>)
      .map((e) => Events2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data368ToJson(Data368 instance) => <String, dynamic>{
  'events': instance.events,
};

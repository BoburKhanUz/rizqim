// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data347.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data347 _$Data347FromJson(Map<String, dynamic> json) => Data347(
  events: (json['events'] as List<dynamic>)
      .map((e) => Events2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data347ToJson(Data347 instance) => <String, dynamic>{
  'events': instance.events,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data402.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data402 _$Data402FromJson(Map<String, dynamic> json) => Data402(
  events: (json['events'] as List<dynamic>)
      .map((e) => Events11.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data402ToJson(Data402 instance) => <String, dynamic>{
  'events': instance.events,
};

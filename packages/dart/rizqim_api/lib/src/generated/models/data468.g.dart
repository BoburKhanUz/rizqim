// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data468.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data468 _$Data468FromJson(Map<String, dynamic> json) => Data468(
  requests: (json['requests'] as List<dynamic>)
      .map((e) => Requests2.fromJson(e as Map<String, dynamic>))
      .toList(),
  missed: (json['missed'] as List<dynamic>)
      .map((e) => Missed.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data468ToJson(Data468 instance) => <String, dynamic>{
  'requests': instance.requests,
  'missed': instance.missed,
};

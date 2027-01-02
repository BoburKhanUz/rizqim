// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data486.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data486 _$Data486FromJson(Map<String, dynamic> json) => Data486(
  requests: (json['requests'] as List<dynamic>)
      .map((e) => Requests2.fromJson(e as Map<String, dynamic>))
      .toList(),
  missed: (json['missed'] as List<dynamic>)
      .map((e) => Missed.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data486ToJson(Data486 instance) => <String, dynamic>{
  'requests': instance.requests,
  'missed': instance.missed,
};

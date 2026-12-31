// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data453.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data453 _$Data453FromJson(Map<String, dynamic> json) => Data453(
  requests: (json['requests'] as List<dynamic>)
      .map((e) => Requests2.fromJson(e as Map<String, dynamic>))
      .toList(),
  missed: (json['missed'] as List<dynamic>)
      .map((e) => Missed.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data453ToJson(Data453 instance) => <String, dynamic>{
  'requests': instance.requests,
  'missed': instance.missed,
};

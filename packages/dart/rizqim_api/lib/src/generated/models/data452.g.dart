// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data452.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data452 _$Data452FromJson(Map<String, dynamic> json) => Data452(
  requests: (json['requests'] as List<dynamic>)
      .map((e) => Requests2.fromJson(e as Map<String, dynamic>))
      .toList(),
  missed: (json['missed'] as List<dynamic>)
      .map((e) => Missed.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data452ToJson(Data452 instance) => <String, dynamic>{
  'requests': instance.requests,
  'missed': instance.missed,
};

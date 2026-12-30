// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data439.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data439 _$Data439FromJson(Map<String, dynamic> json) => Data439(
  requests: (json['requests'] as List<dynamic>)
      .map((e) => Requests2.fromJson(e as Map<String, dynamic>))
      .toList(),
  missed: (json['missed'] as List<dynamic>)
      .map((e) => Missed.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data439ToJson(Data439 instance) => <String, dynamic>{
  'requests': instance.requests,
  'missed': instance.missed,
};

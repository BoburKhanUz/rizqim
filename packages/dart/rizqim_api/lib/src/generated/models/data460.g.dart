// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data460.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data460 _$Data460FromJson(Map<String, dynamic> json) => Data460(
  requests: (json['requests'] as List<dynamic>)
      .map((e) => Requests2.fromJson(e as Map<String, dynamic>))
      .toList(),
  missed: (json['missed'] as List<dynamic>)
      .map((e) => Missed.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data460ToJson(Data460 instance) => <String, dynamic>{
  'requests': instance.requests,
  'missed': instance.missed,
};

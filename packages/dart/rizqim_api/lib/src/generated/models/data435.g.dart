// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data435.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data435 _$Data435FromJson(Map<String, dynamic> json) => Data435(
  requests: (json['requests'] as List<dynamic>)
      .map((e) => Requests2.fromJson(e as Map<String, dynamic>))
      .toList(),
  missed: (json['missed'] as List<dynamic>)
      .map((e) => Missed.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data435ToJson(Data435 instance) => <String, dynamic>{
  'requests': instance.requests,
  'missed': instance.missed,
};

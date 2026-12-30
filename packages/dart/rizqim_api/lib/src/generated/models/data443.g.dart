// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data443.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data443 _$Data443FromJson(Map<String, dynamic> json) => Data443(
  requests: (json['requests'] as List<dynamic>)
      .map((e) => Requests2.fromJson(e as Map<String, dynamic>))
      .toList(),
  missed: (json['missed'] as List<dynamic>)
      .map((e) => Missed.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data443ToJson(Data443 instance) => <String, dynamic>{
  'requests': instance.requests,
  'missed': instance.missed,
};

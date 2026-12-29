// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data436.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data436 _$Data436FromJson(Map<String, dynamic> json) => Data436(
  requests: (json['requests'] as List<dynamic>)
      .map((e) => Requests2.fromJson(e as Map<String, dynamic>))
      .toList(),
  missed: (json['missed'] as List<dynamic>)
      .map((e) => Missed.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data436ToJson(Data436 instance) => <String, dynamic>{
  'requests': instance.requests,
  'missed': instance.missed,
};

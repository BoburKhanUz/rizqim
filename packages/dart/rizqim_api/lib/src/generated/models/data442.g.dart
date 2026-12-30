// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data442.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data442 _$Data442FromJson(Map<String, dynamic> json) => Data442(
  requests: (json['requests'] as List<dynamic>)
      .map((e) => Requests2.fromJson(e as Map<String, dynamic>))
      .toList(),
  missed: (json['missed'] as List<dynamic>)
      .map((e) => Missed.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data442ToJson(Data442 instance) => <String, dynamic>{
  'requests': instance.requests,
  'missed': instance.missed,
};

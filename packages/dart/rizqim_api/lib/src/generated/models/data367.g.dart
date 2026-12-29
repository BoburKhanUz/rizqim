// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data367.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data367 _$Data367FromJson(Map<String, dynamic> json) => Data367(
  requests: (json['requests'] as List<dynamic>)
      .map((e) => Requests.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data367ToJson(Data367 instance) => <String, dynamic>{
  'requests': instance.requests,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data411.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data411 _$Data411FromJson(Map<String, dynamic> json) => Data411(
  requests: (json['requests'] as List<dynamic>)
      .map((e) => Requests.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data411ToJson(Data411 instance) => <String, dynamic>{
  'requests': instance.requests,
};

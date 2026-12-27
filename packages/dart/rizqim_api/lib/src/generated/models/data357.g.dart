// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data357.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data357 _$Data357FromJson(Map<String, dynamic> json) => Data357(
  requests: (json['requests'] as List<dynamic>)
      .map((e) => Requests.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data357ToJson(Data357 instance) => <String, dynamic>{
  'requests': instance.requests,
};

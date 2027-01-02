// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data430.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data430 _$Data430FromJson(Map<String, dynamic> json) => Data430(
  requests: (json['requests'] as List<dynamic>)
      .map((e) => Requests.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data430ToJson(Data430 instance) => <String, dynamic>{
  'requests': instance.requests,
};

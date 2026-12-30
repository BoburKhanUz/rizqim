// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data386.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data386 _$Data386FromJson(Map<String, dynamic> json) => Data386(
  requests: (json['requests'] as List<dynamic>)
      .map((e) => Requests.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data386ToJson(Data386 instance) => <String, dynamic>{
  'requests': instance.requests,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data398.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data398 _$Data398FromJson(Map<String, dynamic> json) => Data398(
  requests: (json['requests'] as List<dynamic>)
      .map((e) => Requests.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data398ToJson(Data398 instance) => <String, dynamic>{
  'requests': instance.requests,
};

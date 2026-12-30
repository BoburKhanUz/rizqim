// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data387.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data387 _$Data387FromJson(Map<String, dynamic> json) => Data387(
  requests: (json['requests'] as List<dynamic>)
      .map((e) => Requests.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data387ToJson(Data387 instance) => <String, dynamic>{
  'requests': instance.requests,
};

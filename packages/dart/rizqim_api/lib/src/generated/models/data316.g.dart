// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data316.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data316 _$Data316FromJson(Map<String, dynamic> json) => Data316(
  requests: (json['requests'] as List<dynamic>)
      .map((e) => Requests.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data316ToJson(Data316 instance) => <String, dynamic>{
  'requests': instance.requests,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data321.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data321 _$Data321FromJson(Map<String, dynamic> json) => Data321(
  requests: (json['requests'] as List<dynamic>)
      .map((e) => Requests.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data321ToJson(Data321 instance) => <String, dynamic>{
  'requests': instance.requests,
};

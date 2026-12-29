// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data195.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data195 _$Data195FromJson(Map<String, dynamic> json) => Data195(
  data: (json['data'] as List<dynamic>)
      .map((e) => Data194.fromJson(e as Map<String, dynamic>))
      .toList(),
  limit: (json['limit'] as num).toInt(),
  totalLimit: (json['total_limit'] as num).toInt(),
  collecting: json['collecting'] as bool,
);

Map<String, dynamic> _$Data195ToJson(Data195 instance) => <String, dynamic>{
  'data': instance.data,
  'limit': instance.limit,
  'total_limit': instance.totalLimit,
  'collecting': instance.collecting,
};

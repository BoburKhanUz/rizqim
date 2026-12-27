// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data148.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data148 _$Data148FromJson(Map<String, dynamic> json) => Data148(
  data: (json['data'] as List<dynamic>)
      .map((e) => Data147.fromJson(e as Map<String, dynamic>))
      .toList(),
  limit: (json['limit'] as num).toInt(),
  totalLimit: (json['total_limit'] as num).toInt(),
  collecting: json['collecting'] as bool,
);

Map<String, dynamic> _$Data148ToJson(Data148 instance) => <String, dynamic>{
  'data': instance.data,
  'limit': instance.limit,
  'total_limit': instance.totalLimit,
  'collecting': instance.collecting,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data204.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data204 _$Data204FromJson(Map<String, dynamic> json) => Data204(
  data: (json['data'] as List<dynamic>)
      .map((e) => Data203.fromJson(e as Map<String, dynamic>))
      .toList(),
  limit: (json['limit'] as num).toInt(),
  totalLimit: (json['total_limit'] as num).toInt(),
  collecting: json['collecting'] as bool,
);

Map<String, dynamic> _$Data204ToJson(Data204 instance) => <String, dynamic>{
  'data': instance.data,
  'limit': instance.limit,
  'total_limit': instance.totalLimit,
  'collecting': instance.collecting,
};

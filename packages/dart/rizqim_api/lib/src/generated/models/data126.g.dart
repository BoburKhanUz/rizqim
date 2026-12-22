// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data126.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data126 _$Data126FromJson(Map<String, dynamic> json) => Data126(
  data: (json['data'] as List<dynamic>)
      .map((e) => Data125.fromJson(e as Map<String, dynamic>))
      .toList(),
  limit: (json['limit'] as num).toInt(),
  totalLimit: (json['total_limit'] as num).toInt(),
  collecting: json['collecting'] as bool,
);

Map<String, dynamic> _$Data126ToJson(Data126 instance) => <String, dynamic>{
  'data': instance.data,
  'limit': instance.limit,
  'total_limit': instance.totalLimit,
  'collecting': instance.collecting,
};

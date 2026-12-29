// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data197.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data197 _$Data197FromJson(Map<String, dynamic> json) => Data197(
  data: (json['data'] as List<dynamic>)
      .map((e) => Data196.fromJson(e as Map<String, dynamic>))
      .toList(),
  limit: (json['limit'] as num).toInt(),
  totalLimit: (json['total_limit'] as num).toInt(),
  collecting: json['collecting'] as bool,
);

Map<String, dynamic> _$Data197ToJson(Data197 instance) => <String, dynamic>{
  'data': instance.data,
  'limit': instance.limit,
  'total_limit': instance.totalLimit,
  'collecting': instance.collecting,
};

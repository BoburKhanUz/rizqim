// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data198.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data198 _$Data198FromJson(Map<String, dynamic> json) => Data198(
  data: (json['data'] as List<dynamic>)
      .map((e) => Data197.fromJson(e as Map<String, dynamic>))
      .toList(),
  limit: (json['limit'] as num).toInt(),
  totalLimit: (json['total_limit'] as num).toInt(),
  collecting: json['collecting'] as bool,
);

Map<String, dynamic> _$Data198ToJson(Data198 instance) => <String, dynamic>{
  'data': instance.data,
  'limit': instance.limit,
  'total_limit': instance.totalLimit,
  'collecting': instance.collecting,
};

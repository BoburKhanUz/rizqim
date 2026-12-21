// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data172.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data172 _$Data172FromJson(Map<String, dynamic> json) => Data172(
  tips: (json['tips'] as List<dynamic>)
      .map((e) => Tips.fromJson(e as Map<String, dynamic>))
      .toList(),
  truncated: json['truncated'] as bool,
);

Map<String, dynamic> _$Data172ToJson(Data172 instance) => <String, dynamic>{
  'tips': instance.tips,
  'truncated': instance.truncated,
};

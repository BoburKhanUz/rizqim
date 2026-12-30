// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data84.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data84 _$Data84FromJson(Map<String, dynamic> json) => Data84(
  notice: json['notice'] == null
      ? null
      : Notice.fromJson(json['notice'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data84ToJson(Data84 instance) => <String, dynamic>{
  'notice': instance.notice,
};

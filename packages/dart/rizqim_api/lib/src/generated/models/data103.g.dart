// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data103.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data103 _$Data103FromJson(Map<String, dynamic> json) => Data103(
  notice: json['notice'] == null
      ? null
      : Notice.fromJson(json['notice'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data103ToJson(Data103 instance) => <String, dynamic>{
  'notice': instance.notice,
};

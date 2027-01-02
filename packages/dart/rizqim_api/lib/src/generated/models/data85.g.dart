// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data85.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data85 _$Data85FromJson(Map<String, dynamic> json) => Data85(
  notice: json['notice'] == null
      ? null
      : Notice.fromJson(json['notice'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data85ToJson(Data85 instance) => <String, dynamic>{
  'notice': instance.notice,
};

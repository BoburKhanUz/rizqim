// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data461.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data461 _$Data461FromJson(Map<String, dynamic> json) => Data461(
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta8.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data461ToJson(Data461 instance) => <String, dynamic>{
  'errors': instance.errors,
  'meta': instance.meta,
};

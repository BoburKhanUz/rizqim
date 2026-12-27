// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data424.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data424 _$Data424FromJson(Map<String, dynamic> json) => Data424(
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta8.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data424ToJson(Data424 instance) => <String, dynamic>{
  'errors': instance.errors,
  'meta': instance.meta,
};

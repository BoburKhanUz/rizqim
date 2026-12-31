// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data531.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data531 _$Data531FromJson(Map<String, dynamic> json) => Data531(
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta8.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data531ToJson(Data531 instance) => <String, dynamic>{
  'errors': instance.errors,
  'meta': instance.meta,
};

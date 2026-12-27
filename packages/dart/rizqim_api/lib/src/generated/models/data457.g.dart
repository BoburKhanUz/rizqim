// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data457.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data457 _$Data457FromJson(Map<String, dynamic> json) => Data457(
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta8.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data457ToJson(Data457 instance) => <String, dynamic>{
  'errors': instance.errors,
  'meta': instance.meta,
};

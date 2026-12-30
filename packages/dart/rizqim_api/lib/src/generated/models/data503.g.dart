// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data503.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data503 _$Data503FromJson(Map<String, dynamic> json) => Data503(
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta8.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data503ToJson(Data503 instance) => <String, dynamic>{
  'errors': instance.errors,
  'meta': instance.meta,
};

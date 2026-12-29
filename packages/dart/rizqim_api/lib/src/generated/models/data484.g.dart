// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data484.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data484 _$Data484FromJson(Map<String, dynamic> json) => Data484(
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta8.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data484ToJson(Data484 instance) => <String, dynamic>{
  'errors': instance.errors,
  'meta': instance.meta,
};

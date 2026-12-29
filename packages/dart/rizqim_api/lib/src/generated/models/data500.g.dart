// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data500.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data500 _$Data500FromJson(Map<String, dynamic> json) => Data500(
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta8.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data500ToJson(Data500 instance) => <String, dynamic>{
  'errors': instance.errors,
  'meta': instance.meta,
};

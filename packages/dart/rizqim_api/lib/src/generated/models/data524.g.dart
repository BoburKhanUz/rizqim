// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data524.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data524 _$Data524FromJson(Map<String, dynamic> json) => Data524(
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta8.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data524ToJson(Data524 instance) => <String, dynamic>{
  'errors': instance.errors,
  'meta': instance.meta,
};

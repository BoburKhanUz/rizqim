// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data507.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data507 _$Data507FromJson(Map<String, dynamic> json) => Data507(
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta8.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data507ToJson(Data507 instance) => <String, dynamic>{
  'errors': instance.errors,
  'meta': instance.meta,
};

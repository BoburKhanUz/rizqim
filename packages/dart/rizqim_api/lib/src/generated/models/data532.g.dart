// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data532.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data532 _$Data532FromJson(Map<String, dynamic> json) => Data532(
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta8.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data532ToJson(Data532 instance) => <String, dynamic>{
  'errors': instance.errors,
  'meta': instance.meta,
};

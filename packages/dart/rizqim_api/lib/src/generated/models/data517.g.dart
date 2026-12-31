// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data517.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data517 _$Data517FromJson(Map<String, dynamic> json) => Data517(
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta8.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data517ToJson(Data517 instance) => <String, dynamic>{
  'errors': instance.errors,
  'meta': instance.meta,
};

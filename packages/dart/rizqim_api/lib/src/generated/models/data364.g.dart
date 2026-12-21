// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data364.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data364 _$Data364FromJson(Map<String, dynamic> json) => Data364(
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta3.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data364ToJson(Data364 instance) => <String, dynamic>{
  'errors': instance.errors,
  'meta': instance.meta,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data516.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data516 _$Data516FromJson(Map<String, dynamic> json) => Data516(
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta8.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data516ToJson(Data516 instance) => <String, dynamic>{
  'errors': instance.errors,
  'meta': instance.meta,
};

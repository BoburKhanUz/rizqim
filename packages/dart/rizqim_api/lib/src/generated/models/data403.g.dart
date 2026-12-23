// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data403.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data403 _$Data403FromJson(Map<String, dynamic> json) => Data403(
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta5.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data403ToJson(Data403 instance) => <String, dynamic>{
  'errors': instance.errors,
  'meta': instance.meta,
};

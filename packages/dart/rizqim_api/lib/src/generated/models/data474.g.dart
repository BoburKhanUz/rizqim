// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data474.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data474 _$Data474FromJson(Map<String, dynamic> json) => Data474(
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta8.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data474ToJson(Data474 instance) => <String, dynamic>{
  'errors': instance.errors,
  'meta': instance.meta,
};

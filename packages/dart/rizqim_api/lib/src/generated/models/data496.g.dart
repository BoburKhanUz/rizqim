// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data496.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data496 _$Data496FromJson(Map<String, dynamic> json) => Data496(
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta8.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data496ToJson(Data496 instance) => <String, dynamic>{
  'errors': instance.errors,
  'meta': instance.meta,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data506.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data506 _$Data506FromJson(Map<String, dynamic> json) => Data506(
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta8.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data506ToJson(Data506 instance) => <String, dynamic>{
  'errors': instance.errors,
  'meta': instance.meta,
};

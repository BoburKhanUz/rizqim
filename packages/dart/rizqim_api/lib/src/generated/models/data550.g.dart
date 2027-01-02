// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data550.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data550 _$Data550FromJson(Map<String, dynamic> json) => Data550(
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta8.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data550ToJson(Data550 instance) => <String, dynamic>{
  'errors': instance.errors,
  'meta': instance.meta,
};

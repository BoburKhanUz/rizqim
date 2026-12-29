// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data498.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data498 _$Data498FromJson(Map<String, dynamic> json) => Data498(
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta8.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data498ToJson(Data498 instance) => <String, dynamic>{
  'errors': instance.errors,
  'meta': instance.meta,
};

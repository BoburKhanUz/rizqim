// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data419.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data419 _$Data419FromJson(Map<String, dynamic> json) => Data419(
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta8.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data419ToJson(Data419 instance) => <String, dynamic>{
  'errors': instance.errors,
  'meta': instance.meta,
};

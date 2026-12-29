// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data475.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data475 _$Data475FromJson(Map<String, dynamic> json) => Data475(
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta8.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data475ToJson(Data475 instance) => <String, dynamic>{
  'errors': instance.errors,
  'meta': instance.meta,
};

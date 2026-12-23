// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'meta7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Meta7 _$Meta7FromJson(Map<String, dynamic> json) => Meta7(
  nextCursor: json['next_cursor'] as String?,
  perPage: (json['per_page'] as num).toInt(),
);

Map<String, dynamic> _$Meta7ToJson(Meta7 instance) => <String, dynamic>{
  'next_cursor': instance.nextCursor,
  'per_page': instance.perPage,
};

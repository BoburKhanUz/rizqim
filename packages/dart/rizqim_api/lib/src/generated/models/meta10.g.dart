// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'meta10.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Meta10 _$Meta10FromJson(Map<String, dynamic> json) => Meta10(
  nextCursor: json['next_cursor'] as String?,
  perPage: (json['per_page'] as num).toInt(),
);

Map<String, dynamic> _$Meta10ToJson(Meta10 instance) => <String, dynamic>{
  'next_cursor': instance.nextCursor,
  'per_page': instance.perPage,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'komitent.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Komitent _$KomitentFromJson(Map<String, dynamic> json) => Komitent(
  status: json['status'] as String?,
  checkedAt: json['checked_at'] as String?,
  detail: json['detail'] as String?,
);

Map<String, dynamic> _$KomitentToJson(Komitent instance) => <String, dynamic>{
  'status': instance.status,
  'checked_at': instance.checkedAt,
  'detail': instance.detail,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'meta7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Meta7 _$Meta7FromJson(Map<String, dynamic> json) => Meta7(
  currentPage: (json['current_page'] as num).toInt(),
  lastPage: (json['last_page'] as num).toInt(),
  perPage: (json['per_page'] as num).toInt(),
  total: (json['total'] as num).toInt(),
);

Map<String, dynamic> _$Meta7ToJson(Meta7 instance) => <String, dynamic>{
  'current_page': instance.currentPage,
  'last_page': instance.lastPage,
  'per_page': instance.perPage,
  'total': instance.total,
};

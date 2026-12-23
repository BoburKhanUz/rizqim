// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'meta4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Meta4 _$Meta4FromJson(Map<String, dynamic> json) => Meta4(
  currentPage: (json['current_page'] as num).toInt(),
  lastPage: (json['last_page'] as num).toInt(),
  perPage: (json['per_page'] as num).toInt(),
  total: (json['total'] as num).toInt(),
);

Map<String, dynamic> _$Meta4ToJson(Meta4 instance) => <String, dynamic>{
  'current_page': instance.currentPage,
  'last_page': instance.lastPage,
  'per_page': instance.perPage,
  'total': instance.total,
};

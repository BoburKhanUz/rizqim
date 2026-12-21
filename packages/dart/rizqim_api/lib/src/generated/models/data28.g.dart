// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data28.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data28 _$Data28FromJson(Map<String, dynamic> json) => Data28(
  data: (json['data'] as List<dynamic>)
      .map((e) => Data27.fromJson(e as Map<String, dynamic>))
      .toList(),
  currentPage: (json['current_page'] as num).toInt(),
  lastPage: (json['last_page'] as num).toInt(),
  perPage: (json['per_page'] as num).toInt(),
  total: (json['total'] as num).toInt(),
);

Map<String, dynamic> _$Data28ToJson(Data28 instance) => <String, dynamic>{
  'data': instance.data,
  'current_page': instance.currentPage,
  'last_page': instance.lastPage,
  'per_page': instance.perPage,
  'total': instance.total,
};

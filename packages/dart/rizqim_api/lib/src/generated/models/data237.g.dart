// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data237.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data237 _$Data237FromJson(Map<String, dynamic> json) => Data237(
  items: (json['items'] as List<dynamic>)
      .map((e) => Items14.fromJson(e as Map<String, dynamic>))
      .toList(),
  total: json['total'] as String,
);

Map<String, dynamic> _$Data237ToJson(Data237 instance) => <String, dynamic>{
  'items': instance.items,
  'total': instance.total,
};

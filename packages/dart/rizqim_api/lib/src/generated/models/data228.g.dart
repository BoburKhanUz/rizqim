// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data228.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data228 _$Data228FromJson(Map<String, dynamic> json) => Data228(
  items: (json['items'] as List<dynamic>)
      .map((e) => Items14.fromJson(e as Map<String, dynamic>))
      .toList(),
  total: json['total'] as String,
);

Map<String, dynamic> _$Data228ToJson(Data228 instance) => <String, dynamic>{
  'items': instance.items,
  'total': instance.total,
};

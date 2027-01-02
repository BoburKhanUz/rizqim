// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data287.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data287 _$Data287FromJson(Map<String, dynamic> json) => Data287(
  items: (json['items'] as List<dynamic>)
      .map((e) => Items24.fromJson(e as Map<String, dynamic>))
      .toList(),
  total: json['total'] as String,
);

Map<String, dynamic> _$Data287ToJson(Data287 instance) => <String, dynamic>{
  'items': instance.items,
  'total': instance.total,
};

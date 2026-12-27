// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data192.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data192 _$Data192FromJson(Map<String, dynamic> json) => Data192(
  items: (json['items'] as List<dynamic>)
      .map((e) => Items10.fromJson(e as Map<String, dynamic>))
      .toList(),
  total: json['total'] as String,
);

Map<String, dynamic> _$Data192ToJson(Data192 instance) => <String, dynamic>{
  'items': instance.items,
  'total': instance.total,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data204.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data204 _$Data204FromJson(Map<String, dynamic> json) => Data204(
  items: (json['items'] as List<dynamic>)
      .map((e) => Items10.fromJson(e as Map<String, dynamic>))
      .toList(),
  total: json['total'] as String,
);

Map<String, dynamic> _$Data204ToJson(Data204 instance) => <String, dynamic>{
  'items': instance.items,
  'total': instance.total,
};

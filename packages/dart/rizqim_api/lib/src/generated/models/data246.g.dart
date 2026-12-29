// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data246.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data246 _$Data246FromJson(Map<String, dynamic> json) => Data246(
  items: (json['items'] as List<dynamic>)
      .map((e) => Items14.fromJson(e as Map<String, dynamic>))
      .toList(),
  total: json['total'] as String,
);

Map<String, dynamic> _$Data246ToJson(Data246 instance) => <String, dynamic>{
  'items': instance.items,
  'total': instance.total,
};

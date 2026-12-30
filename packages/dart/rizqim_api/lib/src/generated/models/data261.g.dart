// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data261.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data261 _$Data261FromJson(Map<String, dynamic> json) => Data261(
  items: (json['items'] as List<dynamic>)
      .map((e) => Items17.fromJson(e as Map<String, dynamic>))
      .toList(),
  total: json['total'] as String,
);

Map<String, dynamic> _$Data261ToJson(Data261 instance) => <String, dynamic>{
  'items': instance.items,
  'total': instance.total,
};

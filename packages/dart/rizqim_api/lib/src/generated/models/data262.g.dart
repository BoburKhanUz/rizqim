// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data262.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data262 _$Data262FromJson(Map<String, dynamic> json) => Data262(
  items: (json['items'] as List<dynamic>)
      .map((e) => Items17.fromJson(e as Map<String, dynamic>))
      .toList(),
  total: json['total'] as String,
);

Map<String, dynamic> _$Data262ToJson(Data262 instance) => <String, dynamic>{
  'items': instance.items,
  'total': instance.total,
};

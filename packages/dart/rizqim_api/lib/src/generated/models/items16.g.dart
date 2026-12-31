// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items16.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items16 _$Items16FromJson(Map<String, dynamic> json) => Items16(
  key: json['key'] as String,
  name: json['name'] as String,
  categoryId: (json['category_id'] as num).toInt(),
  variants: (json['variants'] as List<dynamic>)
      .map((e) => Variants7.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Items16ToJson(Items16 instance) => <String, dynamic>{
  'key': instance.key,
  'name': instance.name,
  'category_id': instance.categoryId,
  'variants': instance.variants,
};

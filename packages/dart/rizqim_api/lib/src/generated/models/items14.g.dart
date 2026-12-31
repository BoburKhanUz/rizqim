// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items14.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items14 _$Items14FromJson(Map<String, dynamic> json) => Items14(
  key: json['key'] as String,
  photo: (json['photo'] as num).toInt(),
  box: json['box'] == null
      ? null
      : Box3.fromJson(json['box'] as Map<String, dynamic>),
  name: json['name'] as String,
  heading: json['heading'] as String,
  categoryId: (json['category_id'] as num?)?.toInt(),
  variants: (json['variants'] as List<dynamic>)
      .map((e) => Variants5.fromJson(e as Map<String, dynamic>))
      .toList(),
  existing: json['existing'] == null
      ? null
      : Existing3.fromJson(json['existing'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Items14ToJson(Items14 instance) => <String, dynamic>{
  'key': instance.key,
  'photo': instance.photo,
  'box': instance.box,
  'name': instance.name,
  'heading': instance.heading,
  'category_id': instance.categoryId,
  'variants': instance.variants,
  'existing': instance.existing,
};

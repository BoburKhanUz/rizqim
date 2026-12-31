// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items17.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items17 _$Items17FromJson(Map<String, dynamic> json) => Items17(
  key: json['key'] as String,
  photo: (json['photo'] as num).toInt(),
  box: json['box'] == null
      ? null
      : Box5.fromJson(json['box'] as Map<String, dynamic>),
  name: json['name'] as String,
  heading: json['heading'] as String,
  categoryId: (json['category_id'] as num?)?.toInt(),
  variants: (json['variants'] as List<dynamic>)
      .map((e) => Variants8.fromJson(e as Map<String, dynamic>))
      .toList(),
  existing: json['existing'] == null
      ? null
      : Existing5.fromJson(json['existing'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Items17ToJson(Items17 instance) => <String, dynamic>{
  'key': instance.key,
  'photo': instance.photo,
  'box': instance.box,
  'name': instance.name,
  'heading': instance.heading,
  'category_id': instance.categoryId,
  'variants': instance.variants,
  'existing': instance.existing,
};

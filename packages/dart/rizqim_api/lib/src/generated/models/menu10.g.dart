// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'menu10.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Menu10 _$Menu10FromJson(Map<String, dynamic> json) => Menu10(
  key: json['key'] as String,
  name: json['name'] as String,
  price: json['price'] as String?,
  categoryId: (json['category_id'] as num?)?.toInt(),
);

Map<String, dynamic> _$Menu10ToJson(Menu10 instance) => <String, dynamic>{
  'key': instance.key,
  'name': instance.name,
  'price': instance.price,
  'category_id': instance.categoryId,
};

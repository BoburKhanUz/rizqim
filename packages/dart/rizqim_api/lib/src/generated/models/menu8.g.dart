// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'menu8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Menu8 _$Menu8FromJson(Map<String, dynamic> json) => Menu8(
  key: json['key'] as String,
  name: json['name'] as String,
  price: json['price'] as String?,
  categoryId: (json['category_id'] as num?)?.toInt(),
);

Map<String, dynamic> _$Menu8ToJson(Menu8 instance) => <String, dynamic>{
  'key': instance.key,
  'name': instance.name,
  'price': instance.price,
  'category_id': instance.categoryId,
};

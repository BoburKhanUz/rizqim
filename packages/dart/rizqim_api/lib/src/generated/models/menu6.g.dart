// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'menu6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Menu6 _$Menu6FromJson(Map<String, dynamic> json) => Menu6(
  key: json['key'] as String,
  name: json['name'] as String,
  price: json['price'] as String?,
  categoryId: (json['category_id'] as num?)?.toInt(),
);

Map<String, dynamic> _$Menu6ToJson(Menu6 instance) => <String, dynamic>{
  'key': instance.key,
  'name': instance.name,
  'price': instance.price,
  'category_id': instance.categoryId,
};

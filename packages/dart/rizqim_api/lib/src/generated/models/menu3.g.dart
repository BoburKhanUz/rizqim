// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'menu3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Menu3 _$Menu3FromJson(Map<String, dynamic> json) => Menu3(
  key: json['key'] as String,
  name: json['name'] as String,
  price: json['price'] as num?,
  categoryId: (json['category_id'] as num?)?.toInt(),
);

Map<String, dynamic> _$Menu3ToJson(Menu3 instance) => <String, dynamic>{
  'key': instance.key,
  'name': instance.name,
  'price': instance.price,
  'category_id': instance.categoryId,
};

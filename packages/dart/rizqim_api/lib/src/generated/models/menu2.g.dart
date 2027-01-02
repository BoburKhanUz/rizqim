// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'menu2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Menu2 _$Menu2FromJson(Map<String, dynamic> json) => Menu2(
  key: json['key'] as String,
  name: json['name'] as String,
  price: json['price'] as String?,
  categoryId: (json['category_id'] as num?)?.toInt(),
);

Map<String, dynamic> _$Menu2ToJson(Menu2 instance) => <String, dynamic>{
  'key': instance.key,
  'name': instance.name,
  'price': instance.price,
  'category_id': instance.categoryId,
};

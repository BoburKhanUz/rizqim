// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'menu5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Menu5 _$Menu5FromJson(Map<String, dynamic> json) => Menu5(
  key: json['key'] as String,
  name: json['name'] as String,
  price: json['price'] as String?,
  categoryId: (json['category_id'] as num?)?.toInt(),
);

Map<String, dynamic> _$Menu5ToJson(Menu5 instance) => <String, dynamic>{
  'key': instance.key,
  'name': instance.name,
  'price': instance.price,
  'category_id': instance.categoryId,
};

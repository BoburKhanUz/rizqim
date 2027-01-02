// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'menu9.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Menu9 _$Menu9FromJson(Map<String, dynamic> json) => Menu9(
  key: json['key'] as String,
  name: json['name'] as String,
  price: json['price'] as String?,
  categoryId: (json['category_id'] as num?)?.toInt(),
);

Map<String, dynamic> _$Menu9ToJson(Menu9 instance) => <String, dynamic>{
  'key': instance.key,
  'name': instance.name,
  'price': instance.price,
  'category_id': instance.categoryId,
};

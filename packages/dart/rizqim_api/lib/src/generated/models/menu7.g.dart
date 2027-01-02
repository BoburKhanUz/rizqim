// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'menu7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Menu7 _$Menu7FromJson(Map<String, dynamic> json) => Menu7(
  key: json['key'] as String,
  name: json['name'] as String,
  price: json['price'] as String?,
  categoryId: (json['category_id'] as num?)?.toInt(),
);

Map<String, dynamic> _$Menu7ToJson(Menu7 instance) => <String, dynamic>{
  'key': instance.key,
  'name': instance.name,
  'price': instance.price,
  'category_id': instance.categoryId,
};

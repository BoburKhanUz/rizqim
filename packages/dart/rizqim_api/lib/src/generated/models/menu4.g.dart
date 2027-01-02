// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'menu4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Menu4 _$Menu4FromJson(Map<String, dynamic> json) => Menu4(
  key: json['key'] as String,
  name: json['name'] as String,
  price: json['price'] as String?,
  categoryId: (json['category_id'] as num?)?.toInt(),
);

Map<String, dynamic> _$Menu4ToJson(Menu4 instance) => <String, dynamic>{
  'key': instance.key,
  'name': instance.name,
  'price': instance.price,
  'category_id': instance.categoryId,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'ingredients5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Ingredients5 _$Ingredients5FromJson(Map<String, dynamic> json) => Ingredients5(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  baseUnit: json['base_unit'] as String,
);

Map<String, dynamic> _$Ingredients5ToJson(Ingredients5 instance) =>
    <String, dynamic>{
      'id': instance.id,
      'name': instance.name,
      'base_unit': instance.baseUnit,
    };

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'prices2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Prices2 _$Prices2FromJson(Map<String, dynamic> json) => Prices2(
  id: (json['id'] as num).toInt(),
  price: json['price'] as String,
  effectiveFrom: json['effective_from'] as String,
  source: json['source'] as String,
  note: json['note'] as String?,
  author: json['author'] as String?,
);

Map<String, dynamic> _$Prices2ToJson(Prices2 instance) => <String, dynamic>{
  'id': instance.id,
  'price': instance.price,
  'effective_from': instance.effectiveFrom,
  'source': instance.source,
  'note': instance.note,
  'author': instance.author,
};

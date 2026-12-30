// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items6 _$Items6FromJson(Map<String, dynamic> json) => Items6(
  name: json['name'] as String,
  quantity: (json['quantity'] as num).toInt(),
  note: json['note'] as String?,
);

Map<String, dynamic> _$Items6ToJson(Items6 instance) => <String, dynamic>{
  'name': instance.name,
  'quantity': instance.quantity,
  'note': instance.note,
};

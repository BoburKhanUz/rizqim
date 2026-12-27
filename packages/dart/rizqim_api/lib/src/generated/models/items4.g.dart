// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items4 _$Items4FromJson(Map<String, dynamic> json) => Items4(
  name: json['name'] as String,
  quantity: (json['quantity'] as num).toInt(),
  note: json['note'] as String?,
);

Map<String, dynamic> _$Items4ToJson(Items4 instance) => <String, dynamic>{
  'name': instance.name,
  'quantity': instance.quantity,
  'note': instance.note,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items7 _$Items7FromJson(Map<String, dynamic> json) => Items7(
  name: json['name'] as String,
  quantity: (json['quantity'] as num).toInt(),
  note: json['note'] as String?,
);

Map<String, dynamic> _$Items7ToJson(Items7 instance) => <String, dynamic>{
  'name': instance.name,
  'quantity': instance.quantity,
  'note': instance.note,
};

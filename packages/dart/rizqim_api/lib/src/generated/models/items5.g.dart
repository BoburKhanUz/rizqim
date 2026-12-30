// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items5 _$Items5FromJson(Map<String, dynamic> json) => Items5(
  name: json['name'] as String,
  quantity: (json['quantity'] as num).toInt(),
  note: json['note'] as String?,
);

Map<String, dynamic> _$Items5ToJson(Items5 instance) => <String, dynamic>{
  'name': instance.name,
  'quantity': instance.quantity,
  'note': instance.note,
};
